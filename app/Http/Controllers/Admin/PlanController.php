<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminAuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePlanRequest;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PlanController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request, 'plans.manage');

        return Inertia::render('Admin/Plans/Index', [
            'plans' => Plan::query()->withCount('subscriptions')->orderBy('amount')->get()
                ->map(fn (Plan $plan): array => [
                    'id' => $plan->getKey(),
                    'name' => $plan->nickname ?: $plan->product,
                    'product' => $plan->product,
                    'amount' => $plan->amount,
                    'currency' => strtoupper((string) $plan->currency),
                    'interval' => $plan->interval,
                    'status' => $plan->status,
                    'subscriptions_count' => $plan->subscriptions_count,
                    'edit_url' => route('admin.plans.edit', $plan),
                ])->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeAdmin($request, 'plans.manage');

        return $this->form(null);
    }

    public function store(SavePlanRequest $request, AdminAuditLogger $audit): RedirectResponse
    {
        $plan = Plan::query()->create($this->attributes($request));
        $audit->record($request, 'plan.created', $plan, metadata: ['name' => $plan->nickname ?: $plan->product]);

        return redirect()->route('admin.plans.edit', $plan)->with('status', 'Plan created successfully.');
    }

    public function edit(Request $request, Plan $plan): Response
    {
        $this->authorizeAdmin($request, 'plans.manage');

        return $this->form($plan);
    }

    public function update(SavePlanRequest $request, Plan $plan, AdminAuditLogger $audit): RedirectResponse
    {
        $plan->update($this->attributes($request));
        $audit->record($request, 'plan.updated', $plan, metadata: ['name' => $plan->nickname ?: $plan->product]);

        return back()->with('status', 'Plan updated successfully.');
    }

    private function authorizeAdmin(Request $request, string $permission): void
    {
        abort_unless($request->user('admin')?->hasAdminPermission($permission), 403);
    }

    private function form(?Plan $plan): Response
    {
        return Inertia::render('Admin/Plans/Form', [
            'mode' => $plan ? 'edit' : 'create',
            'plan' => $plan ? [
                'id' => $plan->getKey(),
                'product' => $plan->product,
                'nickname' => $plan->nickname,
                'description' => $plan->description,
                'features' => implode("\n", $plan->features ?? []),
                'interval' => $plan->interval,
                'amount' => $plan->amount,
                'currency' => strtolower((string) $plan->currency),
                'status' => $plan->status,
            ] : null,
            'action' => $plan ? route('admin.plans.update', $plan) : route('admin.plans.store'),
        ]);
    }

    /** @return array<string, mixed> */
    private function attributes(SavePlanRequest $request): array
    {
        $data = $request->validated();

        return [
            'product' => $data['product'],
            'nickname' => $data['nickname'] ?: null,
            'description' => $data['description'] ?: null,
            'features' => $data['features_list'],
            'interval' => $data['interval'],
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'status' => $data['status'],
        ];
    }
}
