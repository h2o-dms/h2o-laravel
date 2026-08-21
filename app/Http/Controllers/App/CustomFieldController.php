<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomFields\SaveCustomFieldRequest;
use App\Models\CustomCategory;
use App\Models\CustomField;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class CustomFieldController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', CustomField::class);

        $fields = CustomField::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->orderByRaw("status = 'active' desc")
            ->orderBy('section')
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(fn (CustomField $field): array => $this->data($field));

        return Inertia::render('App/CustomFields/Index', [
            'custom_fields' => $fields,
            'sections' => SaveCustomFieldRequest::SECTIONS,
            'create_url' => route('app.custom-fields.create'),
        ]);
    }

    public function create(DealerContext $dealerContext): Response
    {
        Gate::authorize('create', CustomField::class);

        return $this->formResponse('create', null, $dealerContext->id());
    }

    public function store(SaveCustomFieldRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $field = CustomField::query()->create([
            ...$request->attributesForModel(),
            'dealer_id' => $dealerContext->id(),
            'status' => 'active',
        ]);
        $this->syncCategory($field);

        return redirect()->route('app.custom-fields.edit', $field)->with('status', 'Custom field created successfully.');
    }

    public function edit(int $customField, DealerContext $dealerContext): Response
    {
        $field = $this->findField($customField);
        Gate::authorize('view', $field);

        return $this->formResponse('edit', $field, $dealerContext->id());
    }

    public function update(SaveCustomFieldRequest $request, int $customField): RedirectResponse
    {
        $field = $this->findField($customField);
        Gate::authorize('update', $field);

        if ($field->name !== $request->validated('name') && $this->isUsed($field)) {
            throw ValidationException::withMessages([
                'name' => 'This field already contains data. Archive it and create a replacement to preserve historical values.',
            ]);
        }

        $field->update($request->attributesForModel());
        $this->syncCategory($field);

        return back()->with('status', 'Custom field updated successfully.');
    }

    public function archive(int $customField): RedirectResponse
    {
        $field = $this->findField($customField);
        Gate::authorize('archive', $field);
        $field->update(['status' => 'archived']);

        return redirect()->route('app.custom-fields.index')->with('status', 'Custom field archived. Existing values were preserved.');
    }

    public function restore(int $customField): RedirectResponse
    {
        $field = $this->findField($customField);
        Gate::authorize('restore', $field);

        if (CustomField::query()->where('dealer_id', $field->dealer_id)->where('section', $field->section)
            ->where('status', 'active')->whereKeyNot($field->getKey())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $field->name)])->exists()) {
            throw ValidationException::withMessages(['name' => 'An active field with this name already exists in this section.']);
        }

        $field->update(['status' => 'active']);

        return redirect()->route('app.custom-fields.edit', $field)->with('status', 'Custom field restored.');
    }

    private function findField(int $id): CustomField
    {
        return CustomField::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($id);
    }

    private function formResponse(string $mode, ?CustomField $field, int $dealerId): Response
    {
        return Inertia::render('App/CustomFields/Form', [
            'mode' => $mode,
            'custom_field' => $field ? $this->data($field) : null,
            'sections' => SaveCustomFieldRequest::SECTIONS,
            'types' => SaveCustomFieldRequest::TYPES,
            'categories' => CustomCategory::query()->where('dealer_id', $dealerId)->where('status', 'active')
                ->orderBy('category')->pluck('category')->unique()->values(),
            'action' => $field ? route('app.custom-fields.update', $field) : route('app.custom-fields.store'),
            'actions' => $field ? [
                'can_update' => Gate::allows('update', $field),
                'archive_url' => Gate::allows('archive', $field) ? route('app.custom-fields.archive', $field) : null,
                'restore_url' => Gate::allows('restore', $field) ? route('app.custom-fields.restore', $field) : null,
            ] : ['can_update' => true],
        ]);
    }

    /** @return array<string, mixed> */
    private function data(CustomField $field): array
    {
        return [
            'id' => (int) $field->getKey(),
            'name' => $field->name,
            'section' => $field->section,
            'type' => $field->type,
            'category' => $field->category,
            'options' => $field->options ?? [],
            'required' => $field->required === 'yes',
            'status' => $field->status === 'active' ? 'active' : 'inactive',
            'url' => route('app.custom-fields.edit', $field),
        ];
    }

    private function syncCategory(CustomField $field): void
    {
        CustomCategory::query()->firstOrCreate([
            'dealer_id' => $field->dealer_id,
            'category' => $field->category,
        ], ['status' => 'active']);
    }

    private function isUsed(CustomField $field): bool
    {
        $path = '$."'.str_replace('"', '\\"', (string) $field->name).'"';
        $sources = match ($field->section) {
            'contacts' => [['contacts', 'custom']],
            'lead manager' => [['leads', 'custom']],
            'current stock' => [['vehicle_extras', 'custom']],
            'parts' => [['parts_extras', 'custom']],
            'sold cars' => [['sales_extras', 'custom_fields']],
            default => [],
        };

        foreach ($sources as [$table, $column]) {
            if (DB::table($table)->whereNotNull($column)
                ->whereRaw("JSON_EXTRACT({$column}, ?) IS NOT NULL", [$path])->exists()) {
                return true;
            }
        }

        return false;
    }
}
