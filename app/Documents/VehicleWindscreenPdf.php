<?php

namespace App\Documents;

use App\Models\Vehicle;
use App\Vehicles\VehicleAdvertFinance;
use App\Vehicles\VehiclePhotos;
use App\Vehicles\VehicleWebsiteData;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;

final class VehicleWindscreenPdf
{
    public function render(Vehicle $vehicle, string $orientation): string
    {
        File::ensureDirectoryExists(storage_path('framework/cache/mpdf'));
        $pdf = new Mpdf(['format' => 'A4', 'orientation' => $orientation === 'portrait' ? 'P' : 'L',
            'tempDir' => storage_path('framework/cache/mpdf'), 'margin_left' => 15, 'margin_right' => 15, 'margin_top' => 12, 'margin_bottom' => 12]);
        $groups = VehicleWebsiteData::featureOptions($vehicle);
        $names = collect($groups)->flatMap(fn ($group) => $group['features'])->keyBy('id');
        $features = VehicleWebsiteData::featureIds($vehicle->extra?->features);
        $highlights = array_values(array_intersect(VehicleWebsiteData::featureIds($vehicle->extra?->exciting_features), $features));
        $api = $vehicle->extra?->vehicle_api ?? [];
        $currency = $vehicle->dealer?->currency === 'GBP' ? '£' : '€';
        $price = (float) $vehicle->sticker_price;
        $data = [
            'finance' => VehicleAdvertFinance::forVehicle($vehicle),
            'currency' => $currency,
            'photo' => $orientation === 'portrait' ? $this->photo($vehicle) : null,
            'vehicle' => $vehicle, 'orientation' => $orientation,
            'title' => trim($vehicle->make_name.' '.$vehicle->model_name), 'derivative' => $api['trim'] ?? $vehicle->trim,
            'price' => $price > 0 ? $currency.' '.number_format($price, 0, '.', ',') : 'POA',
            'price_including_vat' => (float) $vehicle->extra?->inc_vat_price_api > 0 ? $currency.' '.number_format((float) $vehicle->extra->inc_vat_price_api, 0, '.', ',').' Inc VAT' : null,
            'features' => array_map(fn ($id) => $names[$id]['name'] ?? 'Feature #'.$id, array_slice($highlights ?: $features, 0, 5)),
            'specs' => ['Registration' => $vehicle->registration, 'Engine CC' => $api['engine size'] ?? $vehicle->extra?->engine,
                'Body type' => $api['body type'] ?? $vehicle->extra?->body, 'Fuel' => $api['fuel type'] ?? $vehicle->extra?->fuel,
                'Odometer' => number_format((float) $vehicle->extra?->odometer, 0).' '.($vehicle->extra?->odometer_type === 'm' ? 'miles' : 'km'),
                'Transmission' => $vehicle->extra?->transmission],
        ];
        $pdf->WriteHTML(view('vehicles.windscreen', $data)->render());

        return $pdf->Output('', 'S');
    }

    private function photo(Vehicle $vehicle): ?string
    {
        foreach (VehiclePhotos::names($vehicle) as $name) {
            if ($name !== basename($name) || ! preg_match('/\.(jpe?g|png|webp)$/i', $name)) {
                continue;
            }
            $managed = VehiclePhotos::managed($name);
            $disk = Storage::disk($managed ? 'local' : 'legacy_uploads');
            $path = $managed ? VehiclePhotos::path($vehicle, $name) : 'sys_dealers/'.(int) $vehicle->dealer_id.'/cars/'.(int) $vehicle->id.'/'.$name;
            if ($disk->exists($path) && @getimagesize($disk->path($path)) !== false) {
                return $disk->path($path);
            }
        }

        return null;
    }
}
