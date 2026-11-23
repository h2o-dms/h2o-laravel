<?php

namespace App\Vehicles;

use App\Leads\SalespersonOptions;
use App\Models\DealerApiCredential;
use App\Models\Vehicle;
use App\Sales\Financials\BuildVehicleSaleFinancialInput;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

final class VehicleWebsiteData
{
    public static function featureIds(?array $values): array
    {
        $ids = [];
        foreach ($values ?? [] as $key => $value) {
            $id = str_starts_with((string) $key, 'specs_') ? substr($key, 6) : str_replace('specs_', '', (string) $value);
            if (ctype_digit($id)) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    public static function featureOptions(Vehicle $vehicle): array
    {
        $groups = config('vehicle_features');
        $known = array_merge(...array_map('array_keys', array_values($groups)));
        $unknown = array_diff(self::featureIds($vehicle->extra?->features), $known);
        if ($unknown) {
            $groups['Legacy features'] = array_combine($unknown, array_map(fn ($id) => 'Feature #'.$id, $unknown));
        }

        return collect($groups)->map(fn ($features, $group) => ['name' => $group,
            'features' => collect($features)->map(fn ($name, $id) => ['id' => (int) $id, 'name' => $name])->values()->all()])->values()->all();
    }

    public static function hasStockApi(int $dealerId): bool
    {
        return Schema::hasTable('dealer_api_credentials')
            && DealerApiCredential::query()->where('dealer_id', $dealerId)->where('enabled', true)
                ->whereJsonContains('scopes', 'vehicles')->exists();
    }

    public static function forShow(Vehicle $vehicle): array
    {
        $extra = $vehicle->extra;
        $api = $extra?->vehicle_api ?? [];
        $options = self::featureOptions($vehicle);
        $names = collect($options)->flatMap(fn ($group) => $group['features'])->keyBy('id');
        $features = self::featureIds($extra?->features);
        $highlights = array_values(array_intersect(self::featureIds($extra?->exciting_features), $features));

        $salespeople = self::hasStockApi((int) $vehicle->dealer_id)
            ? app(SalespersonOptions::class)->forDealer((int) $vehicle->dealer_id)
            : null;

        return [
            'salesperson_id' => $salespeople !== null ? $vehicle->salesperson_id : null,
            'salespeople' => $salespeople,
            'price_including_vat' => $extra?->inc_vat_price_api === null ? null : (float) $extra->inc_vat_price_api,
            'derivative' => $api['trim'] ?? $vehicle->trim,
            'engine_cc' => $api['engine size'] ?? $extra?->engine,
            'body_type' => $api['body type'] ?? $extra?->body,
            'fuel_type' => $api['fuel type'] ?? $extra?->fuel,
            'description' => $extra?->vehicle_description ?? '',
            'description_text' => self::plainDescription($extra?->vehicle_description ?? ''),
            'feature_ids' => $features, 'highlight_ids' => $highlights,
            'features' => array_map(fn ($id) => ['id' => $id, 'name' => $names[$id]['name'] ?? 'Feature #'.$id], $features),
            'feature_groups' => $options,
            'retail_history' => self::history($vehicle),
            'can_view_margin' => Gate::allows('viewWebsiteMargin', $vehicle),
            'margin' => Gate::allows('viewWebsiteMargin', $vehicle) ? self::margin($vehicle) : null,
            'update_url' => Gate::allows('update', $vehicle) ? route('app.vehicles.website.update', $vehicle) : null,
            'portrait_url' => route('app.vehicles.windscreen', [$vehicle, 'portrait']),
            'landscape_url' => route('app.vehicles.windscreen', [$vehicle, 'landscape']),
        ];
    }

    public static function plainDescription(string $description): string
    {
        $description = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $description);

        return trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</(?:p|div|li|h[1-6])>~i', "\n", $description)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function history(Vehicle $vehicle): array
    {
        $logs = $vehicle->vehicleLogs ?? collect();
        $nonZero = $logs->filter(fn ($log) => (float) ($log->new_value !== '' ? $log->new_value : $log->new_data) > 0)->values();
        $latest = $logs->first();
        $previous = $nonZero->get(1);
        $oldest = $nonZero->last();
        $new = fn ($log) => $log ? (float) ($log->new_value !== '' ? $log->new_value : $log->new_data) : null;
        $old = $oldest ? (float) ($oldest->old_value !== '' ? $oldest->old_value : $oldest->old_data) : 0;

        return [
            'current_price' => (float) $vehicle->sticker_price, 'current_date' => $latest?->date,
            'last_price' => $new($previous), 'last_date' => $previous?->date,
            'original_price' => $oldest ? ($oldest->event === 'created' ? $new($oldest) : ($old ?: $new($oldest))) : null,
            'original_date' => $oldest?->event === 'created' ? $oldest->date : null,
        ];
    }

    private static function margin(Vehicle $vehicle): ?float
    {
        $price = (float) $vehicle->extra?->inc_vat_price_api ?: (float) $vehicle->sticker_price;
        $sale = $vehicle->currentSale;
        if ($sale && (int) $sale->dealer_id === (int) $vehicle->dealer_id && in_array($vehicle->status, ['sold', 'booked'], true)) {
            $price = (float) $sale->retail_price;
        }
        if ((float) $vehicle->purchase_price < 100 || $price <= 0 || ! $vehicle->vatType || (int) $vehicle->vatType->dealer_id !== (int) $vehicle->dealer_id) {
            return null;
        }
        $input = app(BuildVehicleSaleFinancialInput::class)->preview($vehicle, $vehicle->vatType, now(), number_format($price, 2, '.', ''), '0', '0', []);
        $factor = 1.23;
        if ($vehicle->vatType->scheme === 'margin') {
            $gross = DecimalMoney::cents((string) $price) - $input->taxesAndCharges->netCents() - $input->warrantyCost->netCents() - $input->purchase->grossCents();
            $net = $gross / $factor - $input->administrationCost->netCents() - $input->reconditioningCost->netCents() - $input->aftersalesCost->netCents() - $input->partsCost->netCents();
        } else {
            $totalNet = $input->purchase->netCents() + $input->taxesAndCharges->netCents() + $input->warrantyCost->netCents()
                + $input->administrationCost->netCents() + $input->reconditioningCost->netCents() + $input->aftersalesCost->netCents() + $input->partsCost->netCents() + $input->otherCost->netCents();
            $net = (DecimalMoney::cents((string) $price) - $input->taxesAndCharges->grossCents() - $input->warrantyCost->netCents()) / $factor
                - ($totalNet - $input->taxesAndCharges->grossCents());
        }

        return round($net / 100, 2);
    }
}
