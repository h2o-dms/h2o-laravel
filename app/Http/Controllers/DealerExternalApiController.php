<?php

namespace App\Http\Controllers;

use App\Integrations\DealerApiData;
use App\Models\Dealer;
use App\Models\DealerApiCredential;
use App\Models\Vehicle;
use App\Vehicles\VehiclePhotos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DealerExternalApiController extends Controller
{
    public function index(Request $request, string $resource, DealerApiData $data)
    {
        return response()->json($data->get($request->attributes->get('dealer_api'), $resource, $request->query()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function legacy(Request $request, DealerApiData $data)
    {
        $request->validate(['credentials' => 'nullable|array:secret', 'get' => 'required|array|min:1|max:7', 'update' => 'prohibited']);
        $result = [];
        foreach ($request->input('get') as $resource => $options) {
            if (! in_array($resource, DealerApiCredential::SCOPES, true) || ! is_array($options) || array_diff(array_keys($options), ['filter']) || ! is_array($options['filter'] ?? [])) {
                throw ValidationException::withMessages(['get' => 'Choose a supported read resource and filters.']);
            }
            $records = $data->get($request->attributes->get('dealer_api'), $resource, $options['filter'] ?? [])['data'];
            if ($resource === 'vehicles') {
                $records = array_map(fn ($row) => $row + [
                    'derivative' => $row['trim'], 'engine_size' => $row['engine'], 'body_type' => $row['body'],
                    'stock_list_id' => $row['category_id'], 'date_of_first_reg' => $row['first_reg'],
                    'mileage' => $row['odometer'], 'mileage_unit' => $row['odometer_type'],
                    'vehicle_description' => $row['description'], 'price_inc_vat' => $row['price_including_vat'],
                    'no_doors' => $row['doors'], 'no_seats' => $row['seats'], 'main_image' => $row['images'][0] ?? '',
                ], $records);
            }
            $result[ucfirst($resource)] = $records;
        }

        return response()->json(['Status' => 200, 'Response' => ['Get' => $result]])->header('Cache-Control', 'private, no-store');
    }

    public function photo(int $credential, string $version, int $vehicle, string $filename)
    {
        $key = DealerApiCredential::query()->whereKey($credential)->where(fn ($query) => $query->where(fn ($standard) => $standard->where('enabled', true)->where('token_version', $version))->orWhere(fn ($lovable) => $lovable->whereNotNull('lovable_token_hash')->where('lovable_token_version', $version)))->firstOrFail();
        abort_unless(in_array('vehicles', $key->scopes ?? [], true) && Dealer::query()->whereKey($key->dealer_id)->where('status', 'active')->exists(), 404);
        $model = Vehicle::query()->where('dealer_id', $key->dealer_id)->where('archive', false)->with('extra')
            ->whereHas('extra', fn ($q) => $q->where('advertise', 'yes'))->findOrFail($vehicle);
        abort_unless($filename === basename($filename) && preg_match('/\.(jpe?g|png|webp)$/i', $filename) && in_array($filename, VehiclePhotos::names($model), true), 404);
        $disk = VehiclePhotos::managed($filename) ? 'local' : 'legacy_uploads';
        $path = $disk === 'local' ? VehiclePhotos::path($model, $filename) : 'sys_dealers/'.$key->dealer_id.'/cars/'.$vehicle.'/'.$filename;
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response($path, $filename, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
