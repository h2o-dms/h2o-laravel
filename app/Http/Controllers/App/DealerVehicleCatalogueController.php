<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\VehicleModel;
use App\Tenancy\DealerContext;
use App\Vehicles\VehicleCatalogueTypes;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class DealerVehicleCatalogueController extends Controller
{
    public function index(Request $request, DealerContext $context): Response
    {
        $dealer = $this->dealer($context);
        $types = $dealer->vehicle_catalogue_types ?? [];
        $search = $request->query('global_search', '');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';

        return Inertia::render('App/VehicleCatalogue/Index', [
            'models' => VehicleModel::query()->where('dealer_id', $dealer->id)->orderBy('make')->orderBy('name')->get()
                ->map(fn (VehicleModel $model) => $model->only(['id', 'make', 'name', 'motorcheck_make', 'motorcheck_model', 'status'])
                    + ['update_url' => route('app.vehicle-catalogue.models.update', $model)]),
            'global_models' => VehicleModel::query()->availableToDealer(null)
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->where('make', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
                ->orderBy('make')->orderBy('name')->orderBy('id')
                ->paginate(15, ['id', 'make', 'name', 'status'], 'global_page')
                ->appends($search === '' ? [] : ['global_search' => $search]),
            'global_search' => $search,
            'catalogue_url' => route('app.vehicle-catalogue.index'),
            'makes' => VehicleModel::query()->availableToDealer($dealer->id)->selectable()->orderBy('make')->distinct()->pluck('make'),
            'fuels' => $types['fuels'] ?? [],
            'bodies' => $types['bodies'] ?? [],
            'model_store_url' => route('app.vehicle-catalogue.models.store'),
            'types_update_url' => route('app.vehicle-catalogue.types.update'),
        ]);
    }

    public function saveModel(Request $request, DealerContext $context, ?int $model = null): RedirectResponse
    {
        $dealer = $this->dealer($context);
        $text = $this->validateCatalogueText(...);
        $data = $request->validate([
            'make' => ['required', 'string', 'max:255', $text],
            'name' => ['required', 'string', 'max:255', $text],
            'motorcheck_make' => ['nullable', 'string', 'max:255', $text],
            'motorcheck_model' => ['nullable', 'string', 'max:255', $text],
            'status' => ['required', Rule::in(['active', 'archived'])],
        ]);

        DB::transaction(function () use ($dealer, $model, $data): void {
            Dealer::query()->whereKey($dealer->id)->lockForUpdate()->firstOrFail();
            $models = VehicleModel::query()->where('dealer_id', $dealer->id);
            $record = $model === null ? new VehicleModel : (clone $models)->findOrFail($model);

            if ($models->whereRaw('LOWER(TRIM(make)) = ? AND LOWER(TRIM(name)) = ?', [mb_strtolower($data['make']), mb_strtolower($data['name'])])
                ->when($model !== null, fn ($query) => $query->whereKeyNot($model))->exists()) {
                throw ValidationException::withMessages(['name' => 'This make and model is already in your catalogue.']);
            }

            $record->fill($data + ['dealer_id' => $dealer->id])->save();
        });

        return back()->with('status', 'Dealer make and model saved.');
    }

    public function saveTypes(Request $request, DealerContext $context): RedirectResponse
    {
        $dealer = $this->dealer($context);
        $text = $this->validateCatalogueText(...);
        $rules = [];
        foreach (['fuels' => 35, 'bodies' => 255] as $kind => $maxLength) {
            $rules[$kind] = ['present', 'array', 'list', 'max:200'];
            $rules["{$kind}.*"] = ['array:name,motorcheck,status'];
            $rules["{$kind}.*.name"] = ['required', 'string', "max:{$maxLength}", $text];
            $rules["{$kind}.*.motorcheck"] = ['nullable', 'string', 'max:255'];
            $rules["{$kind}.*.status"] = ['required', Rule::in(['active', 'archived'])];
        }
        $data = $request->validate($rules);
        foreach ($data as $kind => $rows) {
            $names = [];
            $aliases = [];
            foreach ($rows as $index => $row) {
                $name = mb_strtolower($row['name']);
                if (isset($names[$name])) {
                    throw ValidationException::withMessages(["{$kind}.{$index}.name" => 'Use a unique name in this list.']);
                }
                $names[$name] = true;
                if ($row['status'] === 'active') {
                    foreach (VehicleCatalogueTypes::aliases($row) as $alias) {
                        if (isset($aliases[$alias])) {
                            throw ValidationException::withMessages(["{$kind}.{$index}.motorcheck" => 'A Motorcheck value can map to only one active type in this list.']);
                        }
                        $aliases[$alias] = true;
                    }
                }
            }
        }
        $dealer->update(['vehicle_catalogue_types' => $data]);

        return back()->with('status', 'Dealer fuel and body types saved.');
    }

    private function dealer(DealerContext $context): Dealer
    {
        $dealer = Dealer::query()->findOrFail($context->id());
        Gate::authorize('update', $dealer);

        return $dealer;
    }

    private function validateCatalogueText(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && mb_convert_encoding(mb_convert_encoding($value, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') !== $value) {
            $fail('Use characters supported by the vehicle catalogue, such as Latin letters, numbers and standard punctuation.');
        }
    }
}
