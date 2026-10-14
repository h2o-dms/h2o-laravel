<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\CustomCategory;
use App\Models\CustomField;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class CustomFieldGroupController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', CustomField::class);
        $dealerId = $request->user()->dealer_id;
        $counts = CustomField::query()->forDealer($dealerId)->where('status', '!=', 'deleted')
            ->selectRaw('category, COUNT(*) total')->groupBy('category')->pluck('total', 'category');

        return Inertia::render('App/CustomFieldGroups/Index', [
            'groups' => CustomCategory::query()->forDealer($dealerId)->where('status', '!=', 'deleted')->orderBy('category')->get()
                ->map(fn ($group) => ['id' => $group->id, 'name' => $group->category, 'status' => $group->status, 'fields' => (int) ($counts[$group->category] ?? 0)]),
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('create', CustomField::class);
        $data = $this->data($request);
        CustomCategory::query()->create(['dealer_id' => $request->user()->dealer_id, 'category' => $data['name'], 'status' => $data['status']]);

        return back()->with('status', 'Custom field group created.');
    }

    public function update(Request $request, int $group)
    {
        Gate::authorize('create', CustomField::class);
        DB::transaction(function () use ($request, $group): void {
            $record = CustomCategory::query()->forDealer($request->user()->dealer_id)->where('status', '!=', 'deleted')->lockForUpdate()->findOrFail($group);
            $data = $this->data($request, $record->id);
            if ($data['name'] !== $record->category) {
                CustomField::query()->forDealer($record->dealer_id)->where('category', $record->category)->update(['category' => $data['name']]);
            }
            $record->update(['category' => $data['name'], 'status' => $data['status']]);
        });

        return back()->with('status', 'Custom field group updated.');
    }

    private function data(Request $request, ?int $id = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'status' => ['required', 'in:active,inactive']]);
        if (CustomCategory::query()->forDealer($request->user()->dealer_id)->when($id, fn ($q) => $q->whereKeyNot($id))
            ->whereRaw('LOWER(category) = ?', [mb_strtolower($data['name'])])->exists()) {
            throw ValidationException::withMessages(['name' => 'A group with this name already exists.']);
        }

        return $data;
    }
}
