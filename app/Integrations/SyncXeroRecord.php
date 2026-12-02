<?php

namespace App\Integrations;

use App\Invoices\IncomingInvoices;
use App\Models\ContactDeposit;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\JobCard;
use App\Models\OverheadTransaction;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Models\XeroSync;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SyncXeroRecord
{
    public function __construct(private XeroAccountingClient $client, private XeroDocumentPayload $builder) {}

    public function send(string $type, int $id, User $actor, array $selections = []): XeroSync
    {
        Gate::forUser($actor)->authorize('updateAny', Integration::class);

        return $this->sendRecord($type, $id, $actor, $selections);
    }

    public function sendVehiclePurchase(int $vehicleId, User $actor, array $selections = []): XeroSync
    {
        $bill = $this->vehiclePurchase($vehicleId, $actor);

        return $this->sendRecord('document', $bill->financial_document_id, $actor, $selections);
    }

    public function sendFromWorkflow(string $type, int $id, User $actor, string $expectedTenant): XeroSync
    {
        return $this->sendRecord($type, $id, $actor, [], $expectedTenant);
    }

    private function sendRecord(string $type, int $id, User $actor, array $selections, ?string $expectedTenant = null): XeroSync
    {
        return Cache::lock('xero-export:'.$actor->dealer_id.':'.$type.':'.$id, 180)->block(5, function () use ($type, $id, $actor, $selections, $expectedTenant): XeroSync {
            $source = $this->source($type, $id, $actor, $expectedTenant !== null);
            $connection = $this->client->connection($actor->dealer_id);
            $sync = XeroSync::query()->forDealer($actor->dealer_id)->where('entity_type', $type)->where('entity_id', $id)->first();
            if ($expectedTenant !== null && $expectedTenant !== $connection['tenant_id']) {
                $this->invalid('The Xero organisation changed since this request was created. Open the record and try again.');
            }
            $changedOrganisation = $sync && $sync->tenant_id !== $connection['tenant_id'];
            if ($changedOrganisation && ! ($source instanceof FinancialDocument && $this->canRetryInAnotherOrganisation($sync))) {
                $this->invalid($sync->status === 'synced'
                    ? 'This export was already sent to another Xero organisation. Review it there before making any corrections.'
                    : 'This export may already exist in another Xero organisation. Verify it there before sending again.');
            }
            if ($sync?->status === 'synced') {
                if ($source instanceof FinancialDocument) {
                    app(IncomingInvoices::class)->attachToXero($source, $sync);
                }

                return $sync;
            }
            if (filled($source->xero_id)) {
                $this->invalid('This record already has a Xero reference. Verify it in Xero; it cannot be sent again.');
            }
            if ($sync?->status === 'unknown' && $sync->first_sent_at?->lte(now()->subMinutes(5))) {
                $this->invalid('The retry window expired. Verify and link the transaction in Xero before continuing; do not create another copy.');
            }
            if (! $sync || $sync->status === 'failed' || $changedOrganisation) {
                $built = $type === 'deposit' ? $this->builder->deposit($source) : $this->builder->document($source->load('lines'), $selections);
                if ($this->client->connection($actor->dealer_id)['tenant_id'] !== $connection['tenant_id']) {
                    $this->invalid('The Xero organisation changed while preparing this export. Open the record and try again.');
                }
                $sync = DB::transaction(function () use ($actor, $type, $id, $sync, $changedOrganisation, $connection, $built): XeroSync {
                    if ($changedOrganisation) {
                        $sync->attempts()->create(['user_id' => $actor->id, 'status' => 'organisation_changed',
                            'message' => "Unsent or rejected export moved from Xero organisation {$sync->tenant_id} to {$connection['tenant_id']}."]);
                    }

                    return XeroSync::query()->updateOrCreate(['dealer_id' => $actor->dealer_id, 'entity_type' => $type, 'entity_id' => $id],
                        ['tenant_id' => $connection['tenant_id'], ...$built, 'request_key' => (string) Str::uuid(), 'status' => 'prepared', 'first_sent_at' => null,
                            'error' => null, 'remote_id' => null, 'remote_number' => null, 'remote_state' => null, 'checked_at' => null]);
                });
            }
            $token = $this->client->authenticate($actor->dealer_id, $sync->tenant_id);
            $attempt = $sync->attempts()->create(['user_id' => $actor->id, 'status' => 'unknown']);
            $sync->update(['status' => 'unknown', 'first_sent_at' => $sync->first_sent_at ?? now('UTC'), 'error' => null]);
            $this->localState($source, 'unknown', null);
            try {
                $response = $this->client->send($actor->dealer_id, $sync->tenant_id, 'POST', $sync->endpoint, $sync->payload, $sync->request_key, $token);
                $record = $response->json($sync->endpoint.'.0');
                $errors = $record['ValidationErrors'] ?? $response->json('Elements.0.ValidationErrors') ?? [];
                $remoteIdField = $this->remoteIdField($sync);
                if (blank($record[$remoteIdField] ?? null) && blank($response->json('Elements.0.'.$remoteIdField))
                    && ($response->status() === 400 || ($response->successful() && (($record['HasErrors'] ?? false) || $errors)))) {
                    $message = collect($errors)->pluck('Message')->filter()->implode(' ');
                    $message = mb_substr($message ?: 'Xero rejected this record. Review the account, tax and contact settings.', 0, 1500);
                    $sync->update(['status' => 'failed', 'error' => $message]);
                    $attempt->update(['status' => 'failed', 'http_status' => $response->status(), 'message' => $message]);
                    $this->localState($source, 'failed', $message);

                    return $sync->refresh();
                }
                if (! $response->successful() || ! is_array($record)) {
                    throw new \RuntimeException('No confirmed Xero record returned.');
                }
                $this->confirm($sync, $source, $record);
                $attempt->update(['status' => 'synced', 'http_status' => $response->status()]);
            } catch (Throwable $exception) {
                $message = 'Xero did not confirm this export. Retry within five minutes with the same saved request, or verify its remote ID in Xero.';
                $sync->update(['error' => $message]);
                $attempt->update(['status' => 'unknown', 'message' => $message]);
                $this->localState($source, 'unknown', $message);
            }

            $sync->refresh();
            if ($source instanceof FinancialDocument && $sync->status === 'synced') {
                app(IncomingInvoices::class)->attachToXero($source, $sync, $token);
            }

            return $sync;
        });
    }

    private function canRetryInAnotherOrganisation(XeroSync $sync): bool
    {
        if (! in_array($sync->status, ['failed', 'prepared'], true) || filled($sync->remote_id)) {
            return false;
        }

        $attempts = $sync->attempts()->where('status', '!=', 'organisation_changed')->get(['status', 'http_status']);

        return ($attempts->isNotEmpty() || ($sync->status === 'prepared' && $sync->first_sent_at === null))
            && $attempts->every(fn ($attempt): bool => $attempt->status === 'failed'
            && ($attempt->http_status === 400 || ($attempt->http_status >= 200 && $attempt->http_status < 300)));
    }

    public function inspect(XeroSync $sync, User $actor, ?string $remoteId = null): XeroSync
    {
        Gate::forUser($actor)->authorize('updateAny', Integration::class);
        abort_unless($sync->belongsToDealer((int) $actor->dealer_id), 404);

        return $this->inspectRecord($sync, $actor, $remoteId);
    }

    public function inspectVehiclePurchase(int $vehicleId, User $actor, ?string $remoteId = null): XeroSync
    {
        $bill = $this->vehiclePurchase($vehicleId, $actor);
        $sync = XeroSync::query()->forDealer($actor->dealer_id)->where('entity_type', 'document')
            ->where('entity_id', $bill->financial_document_id)->firstOrFail();

        return $this->inspectRecord($sync, $actor, $remoteId);
    }

    private function vehiclePurchase(int $vehicleId, User $actor): VehiclePurchaseBill
    {
        $vehicle = Vehicle::query()->forDealer($actor->dealer_id)->findOrFail($vehicleId);
        Gate::forUser($actor)->authorize('sendSupplierInvoiceToXero', $vehicle);

        return VehiclePurchaseBill::query()->forDealer($actor->dealer_id)->where('vehicle_id', $vehicleId)->firstOrFail();
    }

    private function inspectRecord(XeroSync $sync, User $actor, ?string $remoteId): XeroSync
    {
        return Cache::lock('xero-export:'.$actor->dealer_id.':'.$sync->entity_type.':'.$sync->entity_id, 180)->block(5, function () use ($sync, $actor, $remoteId): XeroSync {
            $sync = $sync->refresh();
            $id = $remoteId ?? $sync->remote_id;
            if (! Str::isUuid($id ?? '')) {
                $this->invalid('Provide the Xero record ID to verify the export.');
            }
            $source = $this->source($sync->entity_type, $sync->entity_id, $actor);
            $response = $this->client->send($actor->dealer_id, $sync->tenant_id, 'GET', $sync->endpoint.'/'.$id);
            $record = $response->successful() ? $response->json($sync->endpoint.'.0') : null;
            if (! is_array($record)) {
                $this->invalid('The Xero record could not be retrieved from the original organisation.');
            }
            $this->confirm($sync, $source, $record);
            $sync->attempts()->create(['user_id' => $actor->id, 'status' => 'verified', 'http_status' => $response->status()]);

            return $sync->refresh();
        });
    }

    private function confirm(XeroSync $sync, ContactDeposit|FinancialDocument $source, array $record): void
    {
        $expected = $sync->payload[$sync->endpoint][0];
        $idField = $this->remoteIdField($sync);
        $net = $vat = 0;
        foreach ($expected['LineItems'] as $line) {
            $net += DecimalMoney::cents((string) $line['UnitAmount']);
            $vat += DecimalMoney::cents((string) ($line['TaxAmount'] ?? 0));
        }
        $date = (string) ($record['DateString'] ?? $record['Date'] ?? '');
        if (preg_match('~^/Date\((\d+)~', $date, $match)) {
            $date = gmdate('Y-m-d', (int) ($match[1] / 1000));
        }
        $numberField = $sync->endpoint === 'CreditNotes' ? 'CreditNoteNumber' : 'InvoiceNumber';
        if (! Str::isUuid($record[$idField] ?? '') || ($record['Type'] ?? '') !== $expected['Type']
            || ($record['Contact']['ContactID'] ?? '') !== $expected['Contact']['ContactID']
            || substr($date, 0, 10) !== $expected['Date']
            || (isset($expected['Reference']) && ($record['Reference'] ?? '') !== $expected['Reference'])
            || DecimalMoney::cents((string) ($record['Total'] ?? -1)) !== $net + $vat
            || ! in_array($record['Status'] ?? '', [$expected['Status'] ?? 'AUTHORISED', 'AUTHORISED', 'PAID'], true)
            || ($sync->endpoint === 'BankTransactions' && (($record['BankAccount'][array_key_first($expected['BankAccount'])] ?? '') !== current($expected['BankAccount'])
                || DecimalMoney::cents((string) ($record['TotalTax'] ?? -1)) !== 0))
            || ($sync->endpoint !== 'BankTransactions' && (($record[$numberField] ?? '') !== $expected[$numberField]
                || ($record['CurrencyCode'] ?? '') !== $expected['CurrencyCode']
                || DecimalMoney::cents((string) ($record['TotalTax'] ?? -1)) !== $vat))) {
            $this->invalid('The Xero record does not match the saved contact, date, reference, currency and totals. Review it before linking.');
        }
        $state = array_intersect_key($record, array_flip(['Status', 'CurrencyCode', 'Total', 'TotalTax', 'AmountPaid', 'AmountDue', 'AmountCredited', 'Payments', 'OverpaymentID']));
        DB::transaction(function () use ($sync, $source, $record, $idField, $numberField, $state): void {
            $sync->update(['status' => 'synced', 'remote_id' => $record[$idField], 'remote_number' => $record[$numberField] ?? $record['Reference'],
                'error' => null, 'remote_state' => $state, 'checked_at' => now('UTC')]);
            if ($source instanceof ContactDeposit) {
                $source->update(['xero_id' => $record['OverpaymentID'] ?? $record[$idField], 'xero_invoice_number' => $record['Reference'],
                    'xero_status' => 'sent', 'sent' => $source->sent ?? now('UTC')]);
            } else {
                $source->update(['xero_id' => $record[$idField], 'xero_sync_status' => 'synced', 'xero_sync_error' => null]);
                $model = match ($source->source_type) {
                    'part_sale' => PartSale::class, 'part_purchase' => PartPurchase::class, 'overhead' => OverheadTransaction::class,
                    'job_card' => JobCard::class, 'vehicle_sale' => Sale::class, 'vehicle_purchase' => VehiclePurchaseBill::class, default => null,
                };
                if ($source->source_type === 'vehicle_purchase') {
                    $bill = VehiclePurchaseBill::query()->forDealer($source->dealer_id)->findOrFail($source->source_id);
                    Vehicle::query()->forDealer($source->dealer_id)->whereKey($bill->vehicle_id)->update(['xero_id' => $record[$idField]]);
                }
                if ($model) {
                    $model::query()->forDealer($source->dealer_id)->whereKey($source->source_id)
                        ->where('financial_document_id', $source->id)->update(['xero_id' => $record[$idField]]);
                }
            }
        });
    }

    private function source(string $type, int $id, User $actor, bool $fromWorkflow = false): ContactDeposit|FinancialDocument
    {
        $model = match ($type) {
            'deposit' => ContactDeposit::class, 'document' => FinancialDocument::class, default => abort(404)
        };
        $source = $model::query()->forDealer($actor->dealer_id)->findOrFail($id);
        if ($fromWorkflow) {
            $owner = $source instanceof ContactDeposit ? $source->user_id : $source->posted_by_user_id;
            abort_unless((int) $owner === (int) $actor->id, 403);
        } else {
            Gate::forUser($actor)->authorize('view', $source);
        }
        if ($source->status === 'deleted' || ($source instanceof FinancialDocument && $source->status !== 'posted')) {
            $this->invalid('This record is no longer available for Xero export.');
        }

        return $source;
    }

    private function localState(ContactDeposit|FinancialDocument $source, string $state, ?string $error): void
    {
        $source->update($source instanceof ContactDeposit ? ['xero_status' => $state] : ['xero_sync_status' => $state, 'xero_sync_error' => $error]);
    }

    private function remoteIdField(XeroSync $sync): string
    {
        return match ($sync->endpoint) {
            'BankTransactions' => 'BankTransactionID',
            'CreditNotes' => 'CreditNoteID',
            default => 'InvoiceID',
        };
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['xero' => $message]);
    }
}
