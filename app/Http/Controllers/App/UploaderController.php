<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\SaveUploaderRequest;
use App\ListViews\ListSorting;
use App\Models\Dealer;
use App\Models\Keyboard;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Tenancy\DealerContext;
use App\Vehicles\SaveVehicleWebsite;
use App\Vehicles\VehicleAdvertFinance;
use App\Vehicles\VehicleData;
use App\Vehicles\VehiclePhotos;
use App\Vehicles\VehicleStatus;
use App\Vehicles\VehicleWebsiteData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class UploaderController extends Controller
{
    private const SORTS = ['newest' => 'vehicles.id', 'registration' => 'vehicles.registration', 'make' => 'vehicles.make_name',
        'model' => 'vehicles.model_name', 'colour' => 'vehicle_extras.colour', 'odometer' => 'vehicle_extras.odometer',
        'retail_price' => 'vehicles.sticker_price', 'key_location' => 'vehicle_extras.key_location_text'];

    public function index(Request $request)
    {
        Gate::authorize('viewUploader', Vehicle::class);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:500'],
            'category' => ['nullable', Rule::in(['all', 'advertised', 'not-advertised'])],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('uploader', array_keys(self::SORTS))], 'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in([25, 50, 100, 200])]]);
        $filters = ['search' => $data['search'] ?? '', 'category' => $data['category'] ?? 'advertised',
            'sort' => $data['sort'] ?? 'newest', 'direction' => $data['direction'] ?? 'desc', 'per_page' => (int) ($data['per_page'] ?? 25)];
        if (str_contains($filters['sort'], ':')) {
            $filters['direction'] = explode(':', $filters['sort'])[1];
        }
        $query = Vehicle::query()->forCurrentDealer()->whereIn('vehicles.status', VehicleStatus::activeValues())->where('vehicles.archive', false);
        if ($filters['search'] !== '') {
            $query->where(function ($pills) use ($filters): void {
                foreach (preg_split('/[\r\n]+/', trim($filters['search'])) as $pill) {
                    if (trim($pill) === '') {
                        continue;
                    }
                    $pills->orWhere(function ($group) use ($pill): void {
                        foreach (preg_split('/\s+/', trim($pill)) as $term) {
                            $group->where(function ($q) use ($term): void {
                                foreach (['make_name', 'model_name', 'registration', 'stock_number'] as $column) {
                                    $q->orWhere('vehicles.'.$column, 'like', '%'.$term.'%');
                                }
                            });
                        }
                    });
                }
            });
        }
        $all = (clone $query)->count();
        $advertised = (clone $query)->whereHas('extra', fn ($q) => $q->where('advertise', 'yes'))->count();
        if ($filters['category'] === 'advertised') {
            $query->whereHas('extra', fn ($q) => $q->where('advertise', 'yes'));
        } elseif ($filters['category'] === 'not-advertised') {
            $query->whereDoesntHave('extra', fn ($q) => $q->where('advertise', 'yes'));
        }
        $vehicles = $query->leftJoin('vehicle_extras', 'vehicle_extras.id', '=', 'vehicles.id')->select('vehicles.*')->with('extra')
            ->tap(function ($query) use ($filters): void {
                if (! app(ListSorting::class)->apply($query, 'uploader', $filters['sort'])) {
                    $query->orderBy(self::SORTS[$filters['sort']], $filters['direction'])->orderByDesc('vehicles.id');
                }
            })
            ->paginate($filters['per_page'])->withQueryString()->through(fn ($vehicle) => $this->summary($vehicle));

        return Inertia::render('App/Uploader/Index', ['vehicles' => $vehicles, 'filters' => $filters,
            'counts' => ['all' => $all, 'advertised' => $advertised, 'not-advertised' => $all - $advertised]]);
    }

    public function edit(int $vehicle, DealerContext $dealer)
    {
        $model = Vehicle::query()->forCurrentDealer()->with(['extra', 'vatType', 'currentSale',
            'vehicleLogs' => fn ($q) => $q->where('dealer_id', $dealer->id())->where('field', 'vehicleStickerPrice')->orderByDesc('date')->orderByDesc('id')])->findOrFail($vehicle);
        Gate::authorize('manageUploader', $model);
        $fields = array_intersect_key(VehicleData::forForm($model), array_flip(['chassis', 'colour', 'transmission', 'odometer', 'doors', 'seats', 'owners',
            'emissions', 'first_reg', 'key_location', 'key_position', 'salesperson_id', 'advertise']));
        $fields['salesperson_id'] = $model->salesperson_id ?: null;
        $keyboards = Keyboard::query()->where('dealer_id', $dealer->id())
            ->where(fn ($q) => $q->where('status', 'active')->orWhere('id', $model->extra?->key_location))
            ->orderBy('name')->get(['id', 'name', 'positions']);
        $salespeople = User::query()->forDealer($dealer->id())->where(fn ($q) => $q->where('id', $model->salesperson_id)
            ->orWhere(fn ($q) => $q->where('status', 'active')->where(fn ($q) => $q
                ->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) IN (?, ?, ?, ?, ?)", ['sales executive', 'sales manager', 'salesperson', 'administrator', 'super admin'])
                ->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) IN (?, ?, ?)", ['sales executive', 'sales manager', 'salesperson']))))
            ->orderBy('name')->get(['id', 'name']);
        $occupied = VehicleExtra::query()->whereKeyNot($model->id)->whereHas('vehicle', fn ($q) => $q->where('dealer_id', $dealer->id())
            ->whereIn('status', VehicleStatus::inventoryCycleValues()))->get(['key_location', 'key_position'])->groupBy('key_location')
            ->map(fn ($rows) => $rows->pluck('key_position')->map(fn ($value) => (int) $value)->all());

        return Inertia::render('App/Uploader/Edit', ['vehicle' => $this->summary($model),
            'details' => [...$fields, 'original_registration' => $model->extra?->import_data['original registration'] ?? $model->extra?->import_data['original_registration'] ?? ''],
            'website' => [...VehicleWebsiteData::forShow($model), 'update_url' => route('app.uploader.update', $model)],
            'finance' => VehicleAdvertFinance::forVehicle($model), 'aprs' => VehicleAdvertFinance::options($model),
            'keyboards' => $keyboards, 'occupied_positions' => $occupied, 'salespeople' => $salespeople,
            'photos' => VehiclePhotos::data($model), 'update_url' => route('app.uploader.update', $model),
            'photos_url' => route('app.uploader.photos.store', $model)]);
    }

    public function update(SaveUploaderRequest $request, int $vehicle, SaveVehicleWebsite $website)
    {
        DB::transaction(function () use ($request, $vehicle, $website): void {
            Dealer::query()->whereKey($request->user()->dealer_id)->lockForUpdate()->firstOrFail();
            $model = Vehicle::query()->forCurrentDealer()->with('extra')->lockForUpdate()->findOrFail($vehicle);
            Gate::authorize('manageUploader', $model);
            $data = $request->validated();
            $deposit = $data['finance_deposit'] ?? $model->extra?->finance_option_api['finance deposit'] ?? 0;
            $price = $data['retail_price'] ?? $model->sticker_price;
            if (is_numeric($deposit) && (float) $deposit > (float) $price) {
                throw ValidationException::withMessages(['finance_deposit' => 'The deposit cannot exceed the retail price.']);
            }
            if (array_key_exists('chassis', $data) && Vehicle::query()->forCurrentDealer()->whereKeyNot($model->id)
                ->whereIn('status', VehicleStatus::inventoryCycleValues())->where('chassis', $data['chassis'])->exists()) {
                throw ValidationException::withMessages(['chassis' => 'This chassis is already in stock.']);
            }
            $extras = array_intersect_key($data, array_flip(['colour', 'transmission', 'odometer', 'doors', 'seats', 'owners', 'emissions', 'first_reg']));
            if (array_key_exists('colour', $extras)) {
                $extras['colour'] ??= '';
            }
            if (array_key_exists('odometer', $extras)) {
                $extras['odometer'] ??= 0;
            }
            if (array_key_exists('advertise', $data)) {
                $extras['advertise'] = $data['advertise'] ? 'yes' : 'no';
                if (! $data['advertise']) {
                    $extras['price_check'] = 'x';
                }
            }
            if (array_key_exists('original_registration', $data)) {
                $extras['import_data'] = [...($model->extra?->import_data ?? []), 'original registration' => $data['original_registration'] ?? '', 'original_registration' => $data['original_registration'] ?? ''];
            }
            if (array_key_exists('key_location', $data) || array_key_exists('key_position', $data)) {
                $board = (int) (array_key_exists('key_location', $data) ? $data['key_location'] : $model->extra?->key_location);
                $position = (int) (array_key_exists('key_position', $data) ? $data['key_position'] : $model->extra?->key_position);
                if ($board && VehicleExtra::query()->where('key_location', $board)->where('key_position', $position)->whereKeyNot($model->id)
                    ->whereHas('vehicle', fn ($q) => $q->where('dealer_id', $model->dealer_id)->whereIn('status', VehicleStatus::inventoryCycleValues()))->exists()) {
                    throw ValidationException::withMessages(['key_position' => 'This key position is already occupied.']);
                }
                $keyboard = $board ? Keyboard::query()->where('dealer_id', $model->dealer_id)->findOrFail($board) : null;
                if (($board > 0) !== ($position > 0) || ($keyboard && $position > (int) $keyboard->positions)) {
                    throw ValidationException::withMessages(['key_position' => 'Choose a valid key board and position.']);
                }
                $extras += ['key_location' => $board, 'key_position' => $position, 'key_location_text' => $keyboard ? $keyboard->name.' ('.$position.')' : ''];
            }
            if (array_key_exists('finance_deposit', $data) || array_key_exists('apr_id', $data)) {
                $extras['finance_option_api'] = $model->extra?->finance_option_api ?? [];
                if (array_key_exists('finance_deposit', $data)) {
                    $extras['finance_option_api']['finance deposit'] = $data['finance_deposit'] ?? 0;
                }
                if (array_key_exists('apr_id', $data)) {
                    $extras['finance_option_api']['vehicle apr'] = $data['apr_id'] ?? '';
                }
            }
            foreach (['finance_option_api' => 'finance_deposit', 'import_data' => 'original_registration'] as $column => $field) {
                if (isset($extras[$column]) && mb_strlen(json_encode($extras[$column])) > 2000) {
                    throw ValidationException::withMessages([$field => 'The saved details must fit within 2000 characters.']);
                }
            }
            $website->handle($model, $data, $request->user());
            $attributes = array_intersect_key($data, array_flip(['chassis', 'salesperson_id']));
            if ($attributes) {
                $model->update($attributes);
            }
            if ($extras) {
                $model->unsetRelation('extra')->load('extra');
                if (! $model->extra) {
                    $extras = [...VehiclePhotos::extraDefaults(), ...$extras];
                }
                $model->extra()->updateOrCreate(['id' => $model->id], $extras);
            }
        });

        return back()->with('status', 'Uploader details saved.');
    }

    private function summary(Vehicle $vehicle): array
    {
        return ['id' => (int) $vehicle->id, 'registration' => $vehicle->registration, 'stock_number' => (int) $vehicle->stock_number,
            'display_name' => trim($vehicle->make_name.' '.$vehicle->model_name.' '.$vehicle->trim),
            'make' => $vehicle->make_name, 'model' => $vehicle->model_name, 'colour' => $vehicle->extra?->colour,
            'odometer' => $vehicle->extra?->odometer === null ? null : (int) $vehicle->extra->odometer,
            'odometer_type' => $vehicle->extra?->odometer_type ?? 'km', 'retail_price' => (float) $vehicle->sticker_price,
            'image' => VehiclePhotos::url($vehicle, $vehicle->extra?->image), 'advertise' => $vehicle->extra?->advertise === 'yes',
            'key_location' => $vehicle->extra?->key_location_text ?: $vehicle->extra?->key_location,
            'days_in_stock' => $vehicle->date_bought ? (int) $vehicle->date_bought->copy()->startOfDay()->diffInDays(now()->startOfDay()) : null,
            'status_label' => VehicleData::statusLabel($vehicle->status),
            'derivative' => $vehicle->extra?->vehicle_api['trim'] ?? $vehicle->trim,
            'website_price' => $vehicle->extra?->inc_vat_price_api === null ? null : (float) $vehicle->extra->inc_vat_price_api,
            'url' => route('app.uploader.edit', $vehicle), 'vehicle_url' => route('app.vehicles.show', $vehicle)];
    }
}
