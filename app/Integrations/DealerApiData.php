<?php

namespace App\Integrations;

use App\Models\Category;
use App\Models\Contact;
use App\Models\DealerApiCredential;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Vehicles\VehiclePhotos;
use App\Vehicles\VehicleWebsiteData;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class DealerApiData
{
    public function get(DealerApiCredential $credential, string $resource, array $filters): array
    {
        abort_unless(in_array($resource, $credential->scopes ?? [], true), 403, 'Resource is not enabled for this key.');
        $rules = ['id' => 'nullable|integer|min:1', 'page' => 'nullable|integer|min:1', 'limit' => 'nullable|integer|min:1|max:300'];
        $rules += match ($resource) {
            'vehicles' => ['stock_number' => 'nullable|integer|min:0', 'make' => 'nullable|string|max:100',
                'model' => 'nullable|string|max:100', 'registration' => 'nullable|string|max:100', 'chassis' => 'nullable|string|max:100',
                'from_date' => 'nullable|date_format:Y-m-d', 'to_date' => 'nullable|date_format:Y-m-d|after_or_equal:from_date',
                'status' => 'nullable|in:stock,booked,sold,awaiting approval'],
            'models' => ['make' => 'nullable|string|max:100', 'model' => 'nullable|string|max:100'],
            'contacts', 'customers', 'suppliers' => ['name' => 'nullable|string|max:100', 'email' => 'nullable|string|max:255', 'county' => 'nullable|string|max:100'],
            default => [],
        };
        if (array_diff(array_keys($filters), array_keys($rules))) {
            throw ValidationException::withMessages(['filter' => 'Unsupported filter.']);
        }
        $filters = Validator::make($filters, $rules)->validate();
        $query = match ($resource) {
            'vehicles' => Vehicle::query()->where('dealer_id', $credential->dealer_id)->where('archive', false)
                ->whereIn('status', ['stock', 'booked', 'sold', 'awaiting approval'])
                ->whereHas('extra', fn ($q) => $q->where('advertise', 'yes'))->with('extra'),
            'contacts', 'customers', 'suppliers' => Contact::query()->where('dealer_id', $credential->dealer_id)->whereNotIn('status', ['deleted', 'archived', 'merged']),
            'vat' => VatType::query()->where('dealer_id', $credential->dealer_id)->where('status', 'active'),
            'stocklists' => Category::query()->where('dealer_id', $credential->dealer_id),
            'models' => VehicleModel::query()->availableToDealer((int) $credential->dealer_id)->selectable(),
            default => abort(404),
        };
        if ($resource === 'customers' || $resource === 'suppliers') {
            $query->whereIn('type', [$resource === 'customers' ? 'customer' : 'supplier', 'both']);
        }
        $columns = match ($resource) {
            'vehicles' => ['stock_number' => 'stock_number', 'make' => 'make_name', 'model' => 'model_name', 'registration' => 'registration', 'chassis' => 'chassis', 'status' => 'status'],
            'models' => ['make' => 'make', 'model' => 'name'],
            default => ['email' => 'email'],
        };
        foreach ($columns as $input => $column) {
            if (isset($filters[$input])) {
                $query->where($column, $filters[$input]);
            }
        }
        if (isset($filters['id'])) {
            $query->whereKey($filters['id']);
        }
        if (isset($filters['name'])) {
            $query->where(fn ($q) => $q->where('first_name', 'like', '%'.$filters['name'].'%')->orWhere('last_name', 'like', '%'.$filters['name'].'%')->orWhere('name', 'like', '%'.$filters['name'].'%'));
        }
        if (isset($filters['county'])) {
            $query->where('address->county', $filters['county']);
        }
        if (isset($filters['from_date'])) {
            $query->whereDate('date_bought', '>=', $filters['from_date']);
        }
        if (isset($filters['to_date'])) {
            $query->whereDate('date_bought', '<=', $filters['to_date']);
        }
        $limit = (int) ($filters['limit'] ?? 300);
        $page = (int) ($filters['page'] ?? 1);
        $total = (clone $query)->count();
        $data = $query->orderBy('id')->forPage($page, $limit)->get()->map(fn ($model) => match ($resource) {
            'vehicles' => $this->vehicle($model, $credential),
            'contacts', 'customers', 'suppliers' => $model->only(['id', 'kind', 'first_name', 'last_name', 'name', 'email', 'phone_number', 'mobile', 'address', 'type', 'status']),
            'vat' => $model->only(['id', 'rate', 'type', 'scheme']) + ['title' => $model->name],
            'stocklists' => ['id' => $model->id, 'title' => $model->name],
            'models' => ['id' => $model->id, 'model' => $model->name, 'make' => $model->make],
        })->all();

        return ['data' => $data, 'meta' => ['page' => $page, 'limit' => $limit, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $limit))]];
    }

    private function vehicle(Vehicle $vehicle, DealerApiCredential $credential): array
    {
        $extra = $vehicle->extra;
        $features = array_replace(...array_values(config('vehicle_features')));

        return $vehicle->only(['id', 'stock_number', 'registration', 'chassis', 'trim', 'status', 'sticker_price', 'type', 'category_id']) + [
            'make' => $vehicle->make_name, 'model' => $vehicle->model_name,
            'year' => $extra->year, 'first_reg' => $extra->first_reg?->toDateString(),
            'fuel' => $extra->fuel, 'body' => $extra->body, 'engine' => $extra->engine, 'colour' => $extra->colour,
            'odometer' => $extra->odometer, 'odometer_type' => $extra->odometer_type, 'transmission' => $extra->transmission,
            'doors' => $extra->doors, 'seats' => $extra->seats, 'emissions' => $extra->emissions,
            'price_including_vat' => $extra->inc_vat_price_api,
            'description' => VehicleWebsiteData::plainDescription((string) $extra->vehicle_description),
            'features' => array_map(fn ($id) => ['id' => $id, 'name' => $features[$id] ?? 'Feature #'.$id], VehicleWebsiteData::featureIds($extra->features)),
            'images' => array_map(fn ($name) => preg_match('~^https?://~i', $name) ? $name : URL::temporarySignedRoute(
                'dealer-api.photo', now()->addMinutes(30), ['credential' => $credential->id, 'version' => $credential->token_version, 'vehicle' => $vehicle->id, 'filename' => $name],
            ), VehiclePhotos::names($vehicle)),
        ];
    }
}
