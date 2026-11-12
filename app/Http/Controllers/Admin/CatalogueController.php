<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminAuditLogger;
use App\Http\Controllers\Controller;
use App\ListViews\ListSorting;
use App\Models\Apr;
use App\Models\Option;
use App\Models\VehicleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class CatalogueController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize($request);
        $sort = $request->validate(['sort' => ['nullable', 'string', app(ListSorting::class)->rule('admin_models')]])['sort'] ?? null;
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? '';

        return Inertia::render('Admin/Catalogue/Index', [
            'aprs' => Apr::query()->withCount('quotes')->orderBy('name')->get(),
            'models' => VehicleModel::query()->availableToDealer(null)->withCount('vehicles')
                ->when($search, fn ($query) => $query->where(fn ($query) => $query->where('make', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')))
                ->orderBy('make')->orderBy('name')
                ->tap(fn ($query) => app(ListSorting::class)->apply($query, 'admin_models', $sort))
                ->paginate(50)->withQueryString(),
            'search' => $search,
            'sort' => $sort,
            'fuels' => $this->options('fuel types'),
            'bodies' => $this->options('body types'),
        ]);
    }

    public function saveApr(Request $request, AdminAuditLogger $audit, ?Apr $apr = null): RedirectResponse
    {
        $this->authorize($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('aprs', 'name')->ignore($apr?->id)],
            'status' => ['required', Rule::in(['active', 'archived'])],
            'periods' => ['required', 'array:3 years,4 years,5 years', 'size:3'],
            'periods.*' => ['required', 'numeric', 'min:0.000001', 'max:10000'],
        ]);
        $apr ??= new Apr;
        $apr->fill($data)->save();
        $audit->record($request, 'catalogue.apr.saved', $apr, metadata: ['name' => $apr->name, 'status' => $apr->status]);

        return back()->with('status', 'APR saved. Existing quote snapshots are preserved.');
    }

    public function saveModel(Request $request, AdminAuditLogger $audit, ?VehicleModel $model = null): RedirectResponse
    {
        $this->authorize($request);
        abort_if($model?->dealer_id !== null, 404);
        $data = $request->validate([
            'make' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255', Rule::unique('models', 'name')->whereNull('dealer_id')->where('make', $request->input('make'))->ignore($model?->id)],
            'motorcheck_make' => ['nullable', 'string', 'max:255'],
            'motorcheck_model' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['active', 'archived'])],
        ]);
        $model ??= new VehicleModel;
        $model->fill($data)->save();
        $audit->record($request, 'catalogue.model.saved', $model, metadata: ['make' => $model->make, 'name' => $model->name, 'status' => $model->status]);

        return back()->with('status', 'Make and model saved. Existing vehicle details are preserved.');
    }

    public function saveTypes(Request $request, AdminAuditLogger $audit): RedirectResponse
    {
        $this->authorize($request);
        $data = $request->validate([
            'fuels' => ['present', 'array', 'max:200'],
            'bodies' => ['present', 'array', 'max:200'],
            'fuels.*.name' => ['required', 'string', 'max:35'],
            'bodies.*.name' => ['required', 'string', 'max:255'],
            'fuels.*.motorcheck' => ['nullable', 'string', 'max:255'],
            'bodies.*.motorcheck' => ['nullable', 'string', 'max:255'],
            'fuels.*.status' => ['required', Rule::in(['active', 'archived'])],
            'bodies.*.status' => ['required', Rule::in(['active', 'archived'])],
        ]);
        foreach (['fuels', 'bodies'] as $kind) {
            $names = array_map(fn ($row) => mb_strtolower(trim($row['name'])), $data[$kind]);
            if (count($names) !== count(array_unique($names))) {
                throw ValidationException::withMessages([$kind => 'Each type must have a unique name.']);
            }
            $aliases = [];
            foreach ($data[$kind] as $row) {
                if ($row['status'] !== 'active') {
                    continue;
                }
                foreach (array_filter(array_map('trim', explode(',', mb_strtolower($row['motorcheck'] ?? '')))) as $alias) {
                    if (isset($aliases[$alias])) {
                        throw ValidationException::withMessages([$kind => 'A Motorcheck value can map to only one active type.']);
                    }
                    $aliases[$alias] = true;
                }
            }
        }
        DB::transaction(function () use ($data): void {
            foreach (['fuels' => 'fuel types', 'bodies' => 'body types'] as $kind => $title) {
                Option::query()->updateOrCreate(['title' => $title], ['value' => json_encode(array_map(fn ($row) => [
                    'name' => trim($row['name']), 'motorcheck' => trim($row['motorcheck'] ?? ''), 'status' => $row['status'],
                ], $data[$kind]), JSON_THROW_ON_ERROR)]);
            }
        });
        $audit->record($request, 'catalogue.types.saved', metadata: ['fuels' => count($data['fuels']), 'bodies' => count($data['bodies'])]);

        return back()->with('status', 'Fuel and body types saved. Archived types remain on existing vehicles.');
    }

    private function options(string $title): array
    {
        $options = json_decode((string) Option::query()->where('title', $title)->value('value'), true);

        return array_map(fn ($row) => ['name' => $row['name'] ?? '', 'motorcheck' => $row['motorcheck'] ?? '', 'status' => $row['status'] ?? 'active'], is_array($options) ? $options : []);
    }

    private function authorize(Request $request): void
    {
        abort_unless($request->user('admin')?->hasAdminPermission('catalogue.manage'), 403);
    }
}
