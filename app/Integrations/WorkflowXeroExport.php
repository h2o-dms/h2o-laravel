<?php

namespace App\Integrations;

use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class WorkflowXeroExport
{
    public function __construct(private DealerIntegrationSettings $settings, private SyncXeroRecord $sync) {}

    public function afterPosting(RedirectResponse $response, User $actor, string $type, ?int $id, bool $automatic = false, ?int $demoPurchase = null): RedirectResponse
    {
        if (! $id || ! ($connection = $this->settings->xeroConnection($actor->dealer_id))) {
            return $response;
        }

        $reviewUrl = match ($type) {
            'vehicle' => $actor->hasOperationalPermission(['accounts', 'sales manager'])
                ? route('app.vehicles.show', [$id, 'supplier_invoice' => 1]).'#supplier-invoice-xero'
                : null,
            'document' => $actor->can('updateAny', Integration::class) ? route('app.financial-documents.show', $id) : null,
            default => null,
        };
        if ($automatic) {
            try {
                if ($demoPurchase !== null) {
                    $this->linkDemoContact($actor, $id, $connection['tenant_id']);
                }
                $this->send($actor, $type, $id, $connection['tenant_id']);
                if ($demoPurchase !== null) {
                    $reviewUrl = $actor->hasOperationalPermission(['accounts', 'sales manager'])
                        ? route('app.vehicles.show', [$demoPurchase, 'supplier_invoice' => 1]) : null;
                    $this->send($actor, 'vehicle', $demoPurchase, $connection['tenant_id']);
                }

                return $response->with('status', $response->getSession()->get('status').($demoPurchase !== null
                    ? ' Both documents were sent to Xero. Review the sale and purchase there to reconcile the demo.'
                    : ' Sent to Xero.'));
            } catch (ValidationException $exception) {
                $response->with('error', $exception->getMessage());
            } catch (Throwable $exception) {
                report($exception);

                $response->with('error', 'The record was saved. Check the export before sending it to Xero again.');
            }

            return $response->with('xero_review_url', $reviewUrl);
        }

        return $response->with('xero_export', [
            'url' => URL::temporarySignedRoute('app.xero.workflow.send', now()->addMinutes(30), [
                'type' => $type, 'id' => $id, 'user' => $actor->id, 'dealer' => $actor->dealer_id,
                'tenant' => $connection['tenant_id'],
            ], absolute: false),
            'review_url' => $reviewUrl,
        ]);
    }

    private function linkDemoContact(User $actor, int $documentId, string $tenant): void
    {
        $document = FinancialDocument::query()->forDealer($actor->dealer_id)->findOrFail($documentId);
        $contact = $document->counterparty()->forDealer($actor->dealer_id)->firstOrFail();
        if (Str::isUuid($contact->xero_id ?? '') && $contact->xero_id !== '00000000-0000-0000-0000-000000000000') {
            return;
        }
        $result = app(SyncXeroContact::class)->send($contact, $actor->id, $tenant);
        if ($result->status !== 'synced') {
            throw ValidationException::withMessages(['xero' => $result->error ?: 'Link the demo contact to Xero before sending both documents.']);
        }
    }

    public function send(User $actor, string $type, int $id, string $expectedTenant): void
    {
        $connection = $this->settings->xeroConnection($actor->dealer_id);
        if (! $connection || $connection['tenant_id'] !== $expectedTenant) {
            throw ValidationException::withMessages(['xero' => 'The dealer’s Xero connection is inactive or changed since the record was saved.']);
        }

        if ($type === 'vehicle') {
            $bill = app(PrepareVehiclePurchaseBill::class)->handle($id, $actor, fromWorkflow: true);
            $id = $bill->financial_document_id;
            $type = 'document';
        }

        $result = $this->sync->sendFromWorkflow($type, $id, $actor, $expectedTenant);
        if ($result->status !== 'synced') {
            throw ValidationException::withMessages(['xero' => $result->error ?: 'Xero did not confirm the export.']);
        }
    }
}
