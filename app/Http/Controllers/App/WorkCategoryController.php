<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardWorkCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class WorkCategoryController extends Controller
{
    public function index()
    {
        $this->authorizeDealer();

        return Inertia::render('App/WorkCategories/Index', [
            'categories' => JobCardWorkCategory::query()->availableToDealer(request()->user()->dealer_id)->where('status', '!=', 'deleted')->orderBy('name')->get()->map(fn ($category) => [
                'id' => $category->id, 'name' => $category->name, 'status' => $category->status, 'job_status' => $category->job_status ?: 'active',
                'mandatory' => in_array((string) $category->mandatory, ['yes', '1', 'on'], true), 'billing_category' => $category->billingCategory(), 'editable' => (int) $category->dealer_id === (int) request()->user()->dealer_id,
            ]), 'billing_categories' => JobCardWorkCategory::CANONICAL_NAMES, 'closed_enabled' => (bool) Dealer::query()->findOrFail(request()->user()->dealer_id)->closed_pipeline_enabled,
        ]);
    }

    public function store(Request $request, ?int $category = null)
    {
        $this->authorizeDealer();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('job_card_work_categories')->where('dealer_id', $request->user()->dealer_id)->ignore($category)],
            'status' => ['required', 'in:active,inactive'], 'job_status' => ['required', 'in:active,closed'], 'mandatory' => ['required', 'boolean'], 'billing_category' => ['required', Rule::in(JobCardWorkCategory::CANONICAL_NAMES)],
        ]);
        $model = $category ? JobCardWorkCategory::query()->where('dealer_id', $request->user()->dealer_id)->findOrFail($category) : new JobCardWorkCategory;
        if ($model->exists && ($model->billingCategory() !== $data['billing_category'] || ($model->job_status ?: 'active') !== $data['job_status'])
            && JobCard::query()->forCurrentDealer()->where('status', 'closed')->where(fn ($query) => $query->where('job_card_work_category_id', $model->id)->orWhere('closed_work_category_id', $model->id))->exists()) {
            throw ValidationException::withMessages(['billing_category' => 'This category is used by closed job cards. Create a new category to change its billing or workflow meaning.']);
        }
        $model->fill([...$data, 'dealer_id' => $request->user()->dealer_id, 'mandatory' => $data['job_status'] === 'closed' && $data['mandatory'] ? '1' : '0'])->save();

        return back()->with('status', 'Work category saved.');
    }

    private function authorizeDealer(): void
    {
        Gate::authorize('update', Dealer::query()->findOrFail(request()->user()->dealer_id));
    }
}
