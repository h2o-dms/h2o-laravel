<?php

namespace App\Vehicles;

use App\Models\Apr;
use App\Models\Vehicle;

final class VehicleAdvertFinance
{
    public static function options(Vehicle $vehicle): array
    {
        return Apr::query()
            ->selectable()
            ->orderBy('name')->get()->map(fn ($apr) => [
                'id' => (int) $apr->id, 'name' => $apr->name, 'periods' => self::periods($apr),
            ])->all();
    }

    public static function periods(Apr $apr): array
    {
        return array_filter(array_intersect_key($apr->periods ?? [], array_flip(['3 years', '4 years', '5 years'])),
            fn ($value) => is_numeric($value) && (float) $value >= 0 && is_finite((float) $value));
    }

    public static function forVehicle(Vehicle $vehicle): array
    {
        $saved = $vehicle->extra?->finance_option_api ?? [];
        $id = (int) ($saved['vehicle apr'] ?? 0);
        $deposit = is_numeric($saved['finance deposit'] ?? null) ? (float) $saved['finance deposit'] : 0;
        $apr = $id ? Apr::query()->find($id) : null;
        $payments = [];
        if ($apr && $deposit >= 0 && $deposit <= (float) $vehicle->sticker_price) {
            foreach (self::periods($apr) as $term => $factor) {
                $payments[$term] = round(((float) $vehicle->sticker_price - $deposit) / 1000 * (float) $factor, 2);
            }
        }

        return ['deposit' => $deposit, 'apr_id' => $apr ? (int) $apr->id : null, 'apr_name' => $apr?->name, 'payments' => $payments];
    }
}
