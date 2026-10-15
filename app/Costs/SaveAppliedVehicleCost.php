<?php

namespace App\Costs;

use App\Models\AppliedCost;
use App\Models\Cost;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Sales\Financials\DecimalMoney;
use App\VatRates\VatRateType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SaveAppliedVehicleCost
{
    public function handle(
        Vehicle $vehicle,
        Cost $cost,
        User $user,
        string $netAmount,
        string $dateApplied,
        ?string $description = null,
        ?AppliedCost $appliedCost = null,
        bool $internalWarranty = false,
        ?VatType $vatOverride = null,
    ): AppliedCost {
        return DB::transaction(function () use (
            $vehicle,
            $cost,
            $user,
            $netAmount,
            $dateApplied,
            $description,
            $appliedCost,
            $internalWarranty,
            $vatOverride,
        ): AppliedCost {
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->getKey());
            $cost = Cost::query()->lockForUpdate()->findOrFail($cost->getKey());
            $cost->loadMissing('purchaseVatType');
            $vatType = $vatOverride ?? $cost->vatTypeFor(VatRateType::Purchases);
            $vatRate = $vatOverride ? (string) $vatOverride->rate : $cost->vatRateFor(VatRateType::Purchases);
            $netCents = DecimalMoney::cents($netAmount);
            $rateBasisPoints = DecimalMoney::rateBasisPoints($vatRate);
            $vatCents = DecimalMoney::percentage($netCents, $rateBasisPoints);
            $now = now('UTC');

            $attributes = [
                'dealer_id' => $vehicle->dealer_id,
                'cost_id' => $cost->getKey(),
                'vehicle_id' => $vehicle->getKey(),
                'status' => 'active',
                'amount' => DecimalMoney::decimal($netCents),
                'vat' => DecimalMoney::decimal($vatCents),
                'gross_amount' => DecimalMoney::decimal($netCents + $vatCents),
                'date_applied' => Carbon::createFromFormat(
                    'Y-m-d',
                    $dateApplied,
                    config('h2o.display_timezone'),
                )->startOfDay()->utc(),
                'applied_by' => $user->name,
                'vat_rate' => $vatRate,
                'vat_type_id' => $vatType?->getKey(),
                'description_line' => $description ?: null,
                'cost_name_snapshot' => $cost->name,
                'cost_category_key_snapshot' => $cost->category_key->value,
                'cost_category_snapshot' => $cost->category_key->label(),
                'is_internal_warranty_snapshot' => $internalWarranty || $cost->is_internal_warranty,
                'cost_description_snapshot' => $cost->description,
                'xero_code_snapshot' => $cost->xero_code,
                'updated_by_user_id' => $user->getKey(),
                'updated_at' => $now,
            ];

            if ($appliedCost === null) {
                return AppliedCost::query()->create([
                    ...$attributes,
                    'created_by_user_id' => $user->getKey(),
                    'created_at' => $now,
                ]);
            }

            $appliedCost->update($attributes);

            return $appliedCost->refresh();
        }, 3);
    }
}
