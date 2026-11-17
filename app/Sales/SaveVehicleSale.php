<?php

namespace App\Sales;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\PaymentPartner;
use App\Models\Sale;
use App\Models\SaleCharge;
use App\Models\SaleExtra;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Sales\Financials\BuildVehicleSaleFinancialInput;
use App\Sales\Financials\PersistSaleFinancialCalculation;
use App\Vehicles\LinkSoldVehicle;
use App\Vehicles\VehicleStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveVehicleSale
{
    public function __construct(
        private readonly BuildVehicleSaleFinancialInput $buildFinancialInput,
        private readonly PersistSaleFinancialCalculation $persistFinancials,
        private readonly SaveTradeInVehicle $saveTradeInVehicle,
        private readonly PostVehicleSaleInvoice $postInvoice,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(Vehicle $vehicle, array $data, User $actor, ?Sale $sale = null): Sale
    {
        return DB::transaction(function () use ($vehicle, $data, $actor, $sale): Sale {
            $dealerId = (int) $actor->dealer_id;
            $dealer = Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            $vehicle = Vehicle::query()->forDealer($dealerId)->lockForUpdate()->findOrFail($vehicle->getKey());
            $sale = $sale === null
                ? null
                : Sale::query()->forDealer($dealerId)->with('financial')->lockForUpdate()->findOrFail($sale->getKey());

            $this->assertStatusTransition($vehicle, $data, $actor, $sale);

            if ($data['status'] === VehicleSaleStatus::Sold->value && ! $dealer->activePeriodContains($data['sale_date'])) {
                $start = $dealer->active_period_start?->format('d/m/Y') ?? 'open';
                $end = $dealer->active_period_end?->format('d/m/Y') ?? 'open';

                throw ValidationException::withMessages([
                    'sale_date' => "The sale date is outside the active period ({$start} to {$end}). Choose a date within the period.",
                ]);
            }

            $customer = Contact::query()->forDealer($dealerId)
                ->whereIn('status', ['active', 'contact'])->whereIn('type', ['customer', 'both'])
                ->findOrFail($data['customer_id']);
            $salesperson = User::query()->forDealer($dealerId)->where('status', 'active')
                ->where(function (Builder $query): void {
                    $query->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) IN (?, ?, ?, ?, ?)", [
                        'sales executive', 'sales manager', 'salesperson', 'administrator', 'super admin',
                    ])->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) IN (?, ?, ?)", [
                        'sales executive', 'sales manager', 'salesperson',
                    ]);
                })->findOrFail($data['salesperson_id']);
            $vatType = VatType::query()->forDealer($dealerId)
                ->where('status', 'active')->where('type', 'sales')->findOrFail($data['vat_type_id']);
            $paymentPartner = ! empty($data['payment_partner_id'])
                ? PaymentPartner::query()->forDealer($dealerId)->salesFinance()->findOrFail($data['payment_partner_id'])
                : null;

            if ($sale === null && $vehicle->sales()->whereNotIn('status', ['cancelled', 'deleted', 'credited'])->exists()) {
                throw ValidationException::withMessages([
                    'vehicle' => 'This vehicle already has an active sale record.',
                ]);
            }

            if ($sale !== null && (
                (int) $sale->dealer_id !== $dealerId
                || (int) $sale->vehicle_id !== (int) $vehicle->getKey()
                || $sale->financial?->invoice_locked_at !== null
            )) {
                throw ValidationException::withMessages([
                    'sale' => 'This vehicle sale can no longer be edited.',
                ]);
            }

            $existingTradeVehicleId = $sale
                ? (int) SaleExtra::query()->whereKey($sale->getKey())->lockForUpdate()->value('trade_vehicle_id')
                : 0;
            $existingTradeVehicle = $existingTradeVehicleId > 0
                ? Vehicle::query()->forDealer($dealerId)->with('extra')->lockForUpdate()->findOrFail($existingTradeVehicleId)
                : null;
            $tradeVehicle = null;

            if (! empty($data['has_trade_in'])) {
                $tradeVehicle = $this->saveTradeInVehicle->handle(
                    $data['trade_in_vehicle'],
                    $customer,
                    $actor,
                    $existingTradeVehicle,
                );
            } elseif ($existingTradeVehicle?->status === VehicleStatus::TradeIn->value
                && $existingTradeVehicle->extra?->trade_in === 'yes') {
                $existingTradeVehicle->update([
                    'status' => VehicleStatus::Archived->value,
                    'archive' => true,
                    'archive_reason' => 'Removed from vehicle sale before completion.',
                    'archive_by' => $actor->name.' - '.$actor->getKey(),
                ]);
                $existingTradeVehicle->extra?->update(['advertise' => 'no']);
            }

            $sale ??= new Sale(['dealer_id' => $dealerId, 'vehicle_id' => $vehicle->getKey()]);
            $accessories = app(VehicleSaleAccessories::class)->resolve($vehicle, $data['accessories'] ?? $sale->extra?->sale_accessories ?? []);
            $salesInvoice = VehicleSalePrice::invoiceGross(
                (string) $data['retail_price'],
                (string) $data['discount'],
                [...($data['charges'] ?? []), ...VehicleSaleAccessories::charges($accessories)],
            );

            $sale->fill([
                'vehicle_id' => $vehicle->getKey(),
                'dealer_id' => $dealerId,
                'date' => CarbonImmutable::createFromFormat('!Y-m-d', $data['sale_date'], config('h2o.display_timezone'))->utc(),
                'expected_date' => filled($data['expected_date'] ?? null)
                    ? CarbonImmutable::createFromFormat('!Y-m-d', $data['expected_date'], config('h2o.display_timezone'))->utc()
                    : null,
                'status' => $data['status'],
                'retail_price' => $salesInvoice,
                'discount' => $data['discount'],
                'salesperson_id' => $salesperson->getKey(),
                'salesperson_name' => $salesperson->name,
                'customer_id' => $customer->getKey(),
                'customer_name' => $this->contactName($customer),
                'payment_partner_id' => $data['payment_partner_id'] ?? null,
                'finance_details' => $data['payment_partner_id'] ? ($data['finance_details'] ?? []) : null,
                'finance_subsidy' => $data['finance_subsidy'],
                'key_terms' => $data['key_terms'] ?: null,
                'days' => $vehicle->date_bought?->startOfDay()->diffInDays(CarbonImmutable::parse($data['sale_date'])) ?? 0,
                'vat' => 0,
                'costs' => 0,
                'net_profit' => 0,
                'gross_profit' => 0,
                'costs_vat' => 0,
                'parts' => 0,
                'parts_vat' => 0,
                'net_invoice' => 0,
                'gross_net_profit' => 0,
            ])->save();

            SaleExtra::query()->updateOrCreate(['id' => $sale->getKey()], [
                'date_recorded' => now('UTC'),
                'recorded_by' => $actor->name,
                'vat_type_id' => $vatType->getKey(),
                'vat_scheme' => strtolower((string) ($vatType->scheme ?: 'margin')),
                'odometer' => $data['odometer'] ?? null,
                'warranty_expiry' => $data['warranty_expiry'] ?? null,
                'payment_method' => $paymentPartner?->name,
                'odometer_type' => $data['odometer_type'],
                'trade_in' => $tradeVehicle ? 'yes' : 'no',
                'trade_vehicle_id' => $tradeVehicle?->getKey(),
                'custom_fields' => [],
                'invoiced_method' => $sale->finance_details ?? $sale->extra?->invoiced_method ?? [],
                'deposit_payments' => $sale->extra?->deposit_payments ?? [],
                'xero_tracking' => $sale->extra?->xero_tracking,
                'company' => $data['company'] ?? $sale->extra?->company ?? '',
                'sale_costs' => [],
                'sale_accessories' => $accessories,
            ]);

            SaleCharge::query()->where('sale_id', $sale->getKey())->update(['status' => 'archived']);
            foreach (array_values($data['charges'] ?? []) as $index => $charge) {
                $net = round((float) $charge['net_amount'], 2);
                $vat = round($net * (float) $charge['vat_rate'] / 100, 2);
                SaleCharge::query()->create([
                    'sale_id' => $sale->getKey(),
                    'dealer_id' => $dealerId,
                    'vat_type_id' => $charge['vat_type_id'] ?? null,
                    'description' => trim($charge['description']),
                    'net_amount' => $net,
                    'vat_rate' => $charge['vat_rate'],
                    'vat_amount' => $vat,
                    'gross_amount' => $net + $vat,
                    'sort_order' => $index,
                    'status' => 'active',
                ]);
            }

            $sale->load(['charges', 'extra', 'financial']);
            $vehicle->load('appliedCosts');
            $financial = $this->persistFinancials->handle(
                $sale,
                $this->buildFinancialInput->handle($sale, $vehicle, $vatType),
            );

            if ($data['status'] === VehicleSaleStatus::Sold->value) {
                $this->postInvoice->handle($sale, $actor);
                app(LinkSoldVehicle::class)->handle($vehicle, $customer);
                $financial->update(['invoice_locked_at' => $financial->invoice_locked_at ?? now('UTC')]);
                $tradeVehicle?->update([
                    'status' => VehicleStatus::Stock->value,
                    'date_bought' => $sale->date,
                    'archive' => false,
                    'archive_reason' => null,
                    'archive_by' => null,
                ]);
            }

            $vehicle->update(['status' => $data['status'], 'archive' => 0]);

            return $sale->fresh([
                'charges', 'customer', 'extra.vatType', 'financial', 'financialDocument',
                'paymentPartner', 'salesperson', 'vehicle',
            ]);
        }, 3);
    }

    private function contactName(Contact $contact): string
    {
        return trim((string) $contact->name)
            ?: trim(implode(' ', array_filter([$contact->first_name, $contact->last_name])))
            ?: "Contact #{$contact->getKey()}";
    }

    private function assertStatusTransition(Vehicle $vehicle, array $data, User $actor, ?Sale $sale): void
    {
        $current = $sale?->status;
        $target = (string) ($data['status'] ?? '');

        if ($sale === null && $vehicle->status !== VehicleStatus::Stock->value) {
            throw ValidationException::withMessages([
                'vehicle' => 'Only an in-stock vehicle can be sent to awaiting invoice.',
            ]);
        }

        if (! VehicleSaleStatus::allowsTransition($current, $target)) {
            $message = match ($current) {
                null => 'A stock vehicle must first be sent to awaiting invoice.',
                VehicleSaleStatus::AwaitingInvoice->value => 'The sale must be sent to awaiting approval before it can be completed.',
                VehicleSaleStatus::AwaitingApproval->value => 'An awaiting-approval sale can only be updated or completed.',
                default => 'This vehicle sale can no longer change status.',
            };

            throw ValidationException::withMessages(['status' => $message]);
        }

        if ($current !== null
            && $target !== $current
            && ! $actor->hasOperationalPermission('sales manager')) {
            throw ValidationException::withMessages([
                'status' => 'Only a sales manager or administrator can advance a vehicle sale.',
            ]);
        }
    }
}
