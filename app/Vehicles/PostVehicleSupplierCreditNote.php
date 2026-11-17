<?php

namespace App\Vehicles;

use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Integrations\DealerIntegrationSettings;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleSupplierCreditNote;
use App\Sales\Financials\DecimalMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PostVehicleSupplierCreditNote
{
    public function __construct(
        private readonly DealerDocumentNumber $numbers,
        private readonly FinancialDocumentRegistrar $documents,
    ) {}

    /** @param array{document_date:string,supplier_reference:?string,reason:string} $data */
    public function handle(Vehicle $vehicle, array $data, User $actor): VehicleSupplierCreditNote
    {
        return DB::transaction(function () use ($vehicle, $data, $actor): VehicleSupplierCreditNote {
            $dealerId = (int) $actor->dealer_id;
            $dealer = Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            $vehicle = Vehicle::query()
                ->where('dealer_id', $dealerId)
                ->with(['extra', 'supplier', 'vatType', 'vehicleType'])
                ->lockForUpdate()
                ->findOrFail($vehicle->getKey());

            if ($credit = $vehicle->supplierCreditNote()->whereNotNull('financial_document_id')->first()) {
                Gate::forUser($actor)->authorize('viewPurchaseAccounting', $vehicle);

                return $credit;
            }

            Gate::forUser($actor)->authorize('createSupplierCreditNote', $vehicle);
            $this->validateEligibility($vehicle);
            $this->validateDate($dealer, $data['document_date']);

            $supplier = Contact::query()
                ->where('dealer_id', $dealerId)
                ->whereIn('status', ['active', 'contact'])
                ->whereIn('type', ['supplier', 'both'])
                ->lockForUpdate()
                ->findOrFail($vehicle->supplier_id);
            $vatType = VatType::query()
                ->where('dealer_id', $dealerId)
                ->where('type', 'purchases')
                ->where('parts', false)
                ->lockForUpdate()
                ->findOrFail($vehicle->vat_type_id);
            $gross = DecimalMoney::cents((string) $vehicle->purchase_price);
            $vat = DecimalMoney::cents((string) $vehicle->vat);
            $net = $gross - $vat;

            if ($gross <= 0 || $vat < 0 || $net < 0) {
                throw ValidationException::withMessages([
                    'vehicle' => 'The stored vehicle purchase values are not valid for a supplier credit note.',
                ]);
            }

            $number = $this->numbers->next($dealerId, FinancialDocumentFamily::SupplierCreditNote->value);
            $credit = VehicleSupplierCreditNote::query()->create([
                'dealer_id' => $dealerId,
                'vehicle_id' => $vehicle->getKey(),
                'supplier_id' => $supplier->getKey(),
                'vat_type_id' => $vatType->getKey(),
                'number' => $number,
                'document_date' => $data['document_date'],
                'supplier_reference' => $data['supplier_reference'],
                'reason' => $data['reason'],
                'vat_rate' => $vatType->rate,
                'net_total' => DecimalMoney::decimal($net),
                'vat_total' => DecimalMoney::decimal($vat),
                'gross_total' => DecimalMoney::decimal($gross),
                'posted_at' => now('UTC'),
                'posted_by_user_id' => $actor->getKey(),
            ]);

            $description = trim(implode(' ', array_filter([
                'Vehicle return',
                $vehicle->registration,
                $vehicle->make_name,
                $vehicle->model_name,
                $vehicle->trim,
            ])));
            $fallback = app(DealerIntegrationSettings::class)->xeroAccountCode((int) $vehicle->dealer_id, $vehicle->isNewVehicle() ? 'new_vehicle_purchases' : 'used_vehicle_purchases');
            $xeroCode = $vehicle->vehicleType?->xeroCode('purchase', $vehicle->vatType?->scheme, $fallback) ?? $fallback;
            $document = $this->documents->register($credit, 'vehicle_supplier_credit_note', [
                'family' => FinancialDocumentFamily::SupplierCreditNote,
                'direction' => FinancialDocumentDirection::Payable,
                'type' => FinancialDocumentType::CreditNote,
                'number' => $number,
                'date' => $data['document_date'],
                'contact' => $supplier,
                'name' => $this->supplierName($supplier),
                'address' => $supplier->address ?? [],
                'email' => $supplier->email ?: null,
                'phone' => $supplier->phone_number ?: $supplier->mobile,
                'reference' => $data['supplier_reference'] ?: $data['reason'],
                'currency' => $dealer->currency ?: 'EUR',
                'net' => DecimalMoney::decimal($net),
                'vat' => DecimalMoney::decimal($vat),
                'gross' => DecimalMoney::decimal($gross),
                'lines' => [[
                    'source_type' => 'vehicle_supplier_credit_note',
                    'source_id' => (int) $credit->getKey(),
                    'item_id' => (int) $vehicle->getKey(),
                    'item_type' => 'vehicle',
                    'code' => $vehicle->stock_number ? (string) $vehicle->stock_number : $vehicle->registration,
                    'description' => $description,
                    'quantity' => '1.000',
                    'unit_net' => DecimalMoney::decimal($net),
                    'vat_rate' => (string) $vatType->rate,
                    'net' => DecimalMoney::decimal($net),
                    'vat' => DecimalMoney::decimal($vat),
                    'gross' => DecimalMoney::decimal($gross),
                    'xero_code' => $xeroCode,
                ]],
            ], $actor);

            $archiveReason = 'New vehicle returned to supplier on '.$document->label().'. '.$data['reason'];
            $vehicle->update([
                'status' => VehicleStatus::Archived->value,
                'archive' => true,
                'archive_reason' => Str::limit($archiveReason, 100, ''),
                'archive_by' => Str::limit($actor->name.' - '.$actor->getKey(), 100, ''),
            ]);
            $vehicle->extra?->update(['advertise' => 'no']);
            $vehicle->notes()->create([
                'dealer_id' => $dealerId,
                'content' => $archiveReason,
                'author_user_id' => $actor->getKey(),
                'author_name' => $actor->name,
                'type' => 'general',
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            return $credit->load(['financialDocument.lines', 'postedBy', 'supplier', 'vatType', 'vehicle']);
        }, 3);
    }

    private function validateEligibility(Vehicle $vehicle): void
    {
        if ($vehicle->status !== VehicleStatus::Stock->value || $vehicle->archive) {
            throw ValidationException::withMessages([
                'vehicle' => 'Only a new vehicle currently in stock can be returned to its supplier.',
            ]);
        }
        if (! $vehicle->isNewVehicle()) {
            throw ValidationException::withMessages([
                'vehicle' => 'Supplier vehicle credit notes are available only for new vehicles.',
            ]);
        }
        if ($vehicle->extra?->trade_in === 'yes' || ! $vehicle->supplier_id) {
            throw ValidationException::withMessages([
                'vehicle' => 'A trade-in or vehicle without a supplier cannot be returned through this flow.',
            ]);
        }
        if (! $vehicle->vat_type_id) {
            throw ValidationException::withMessages([
                'vehicle' => 'The vehicle requires a purchase VAT type before it can be returned.',
            ]);
        }
        if ($vehicle->sales()->whereNotIn('status', ['cancelled', 'credited', 'deleted'])->exists()) {
            throw ValidationException::withMessages([
                'vehicle' => 'A vehicle with an active sales workflow cannot be returned to its supplier.',
            ]);
        }
        if ($vehicle->supplierCreditNote()->exists()) {
            throw ValidationException::withMessages([
                'vehicle' => 'A supplier credit note has already been posted for this vehicle.',
            ]);
        }
    }

    private function validateDate(Dealer $dealer, string $dateValue): void
    {
        $date = CarbonImmutable::createFromFormat('Y-m-d', $dateValue, 'UTC')->startOfDay();

        if ($dealer->active_period_start && $date->lt($dealer->active_period_start->startOfDay())) {
            throw ValidationException::withMessages([
                'document_date' => 'The document date is before the dealer active accounting period.',
            ]);
        }
        if ($dealer->active_period_end && $date->gt($dealer->active_period_end->endOfDay())) {
            throw ValidationException::withMessages([
                'document_date' => 'The document date is after the dealer active accounting period.',
            ]);
        }
    }

    private function supplierName(Contact $supplier): string
    {
        return trim((string) $supplier->name)
            ?: trim(implode(' ', array_filter([$supplier->first_name, $supplier->last_name])))
            ?: "Supplier #{$supplier->getKey()}";
    }
}
