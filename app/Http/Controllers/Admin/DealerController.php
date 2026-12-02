<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminAuditLogger;
use App\Admin\DealerDefaults;
use App\Admin\DealerSubscriptionManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveDealerRequest;
use App\ListViews\ListSorting;
use App\Mail\DealerWelcomeMail;
use App\Models\Dealer;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class DealerController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request, 'dealers.view');
        $sort = $request->validate(['sort' => ['nullable', 'string', app(ListSorting::class)->rule('admin_dealers')]])['sort'] ?? null;
        $search = trim((string) $request->query('search'));
        $status = (string) $request->query('status', 'active');

        $dealers = Dealer::query()
            ->with(['subscription.plan'])
            ->withCount(['users' => fn ($query) => $query->where('status', 'active')])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            }))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderBy('name')
            ->tap(fn ($query) => app(ListSorting::class)->apply($query, 'admin_dealers', $sort))
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Dealer $dealer): array => $this->dealerRow($dealer));

        return Inertia::render('Admin/Dealers/Index', [
            'dealers' => $dealers,
            'filters' => compact('search', 'status', 'sort'),
            'can_manage' => $request->user('admin')->hasAdminPermission('dealers.manage'),
            'can_impersonate' => $request->user('admin')->hasAdminPermission('impersonate'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeAdmin($request, 'dealers.manage');

        return Inertia::render('Admin/Dealers/Form', [
            'mode' => 'create',
            'dealer' => null,
            'plans' => $this->planOptions(),
            'action' => route('admin.dealers.store'),
            'can_impersonate' => false,
        ]);
    }

    public function store(
        SaveDealerRequest $request,
        DealerSubscriptionManager $subscriptions,
        AdminAuditLogger $audit,
        DealerDefaults $defaults,
    ): RedirectResponse {
        $data = $request->validated();
        $temporaryPassword = Str::random(20);

        $dealer = DB::transaction(function () use ($data, $subscriptions, $request, $defaults, $temporaryPassword, $audit): Dealer {
            $dealer = Dealer::query()->create([
                'name' => $data['name'],
                'address' => [],
                'email' => $data['email'],
                'reply_to_name' => $data['reply_to_name'] ?: null,
                'reply_to_email' => $data['reply_to_email'] ?: null,
                'contact_number' => $data['contact_number'],
                'status' => $data['status'],
                'invoice' => [],
                'quote' => [],
                'multi_address' => [],
                'parts_depreciation' => [],
                'currency' => $data['currency'],
                'monthly_value' => $data['monthly_value'] ?? '0.00',
                'simi' => $data['simi'] ?? false,
                'sales_sheet' => $data['sales_sheet'] ?? 0,
                'closed_pipeline_enabled' => $data['closed_pipeline_enabled'] ?? false,
                'onboarding_pending' => true,
                ...array_intersect_key($data, ['health_check_enabled' => true]),
                'subscription_id' => null,
            ]);

            $subscriptions->update($dealer, $data);

            $defaults->create($dealer, $request->user('admin'), $data['first_name'], $data['last_name'], $temporaryPassword);

            $audit->record($request, 'dealer.created', $dealer, $dealer, [
                'name' => $dealer->name,
                'monthly_value' => $dealer->monthly_value,
                'plan_id' => $data['plan_id'] ?? null,
                'simi' => $dealer->simi,
                'sales_sheet' => $dealer->sales_sheet,
                'closed_pipeline_enabled' => $dealer->closed_pipeline_enabled,
            ]);

            return $dealer;
        });

        $redirect = redirect()->route('admin.dealers.edit', $dealer);
        $administratorName = trim($data['first_name'].' '.$data['last_name']);
        $mailer = config('mail.default');

        if (config("mail.mailers.{$mailer}.transport") === 'smtp') {
            try {
                Mail::to($dealer->email)->send(new DealerWelcomeMail($dealer->name, $administratorName, $dealer->email, $temporaryPassword));

                return $redirect->with('status', 'Dealer created. The administrator login details were sent by email.');
            } catch (Throwable $exception) {
                Log::warning('Dealer welcome email could not be sent.', ['dealer_id' => $dealer->id, 'exception' => $exception::class]);
            }
        }

        return $redirect->with('status', 'Dealer created with standard views, reports and sample data.')
            ->with('error', 'The welcome email could not be sent. Share the temporary credentials securely.')
            ->with('temporary_password', $temporaryPassword)
            ->with('temporary_password_for', $administratorName);
    }

    public function edit(Request $request, Dealer $dealer): Response
    {
        $this->authorizeAdmin($request, 'dealers.manage');
        $dealer->load(['subscription.plan', 'users' => fn ($query) => $query->orderBy('name')]);

        return Inertia::render('Admin/Dealers/Form', [
            'mode' => 'edit',
            'dealer' => $this->dealerForm($dealer),
            'plans' => $this->planOptions(),
            'action' => route('admin.dealers.update', $dealer),
            'can_impersonate' => $request->user('admin')->hasAdminPermission('impersonate'),
        ]);
    }

    public function update(
        SaveDealerRequest $request,
        Dealer $dealer,
        DealerSubscriptionManager $subscriptions,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $data = $request->validated();
        $auditedFields = ['name', 'email', 'status', 'currency', 'monthly_value', 'subscription_id', 'simi', 'sales_sheet', 'closed_pipeline_enabled', 'health_check_enabled'];
        $before = $dealer->only($auditedFields);

        DB::transaction(function () use ($data, $dealer, $subscriptions): void {
            $dealer->update([
                'name' => $data['name'],
                'email' => $data['email'],
                'reply_to_name' => $data['reply_to_name'] ?: null,
                'reply_to_email' => $data['reply_to_email'] ?: null,
                'contact_number' => $data['contact_number'],
                'status' => $data['status'],
                'currency' => $data['currency'],
                'monthly_value' => $data['monthly_value'] ?? $dealer->monthly_value,
                'simi' => $data['simi'] ?? $dealer->simi,
                'sales_sheet' => $data['sales_sheet'] ?? $dealer->sales_sheet,
                'closed_pipeline_enabled' => $data['closed_pipeline_enabled'] ?? $dealer->closed_pipeline_enabled,
                ...array_intersect_key($data, ['health_check_enabled' => true]),
            ]);
            $subscriptions->update($dealer, $data);
        });

        $audit->record($request, 'dealer.updated', $dealer, $dealer, [
            'before' => $before,
            'after' => $dealer->fresh()->only($auditedFields),
        ]);

        return back()->with('status', 'Dealer updated successfully.');
    }

    public function archive(Request $request, Dealer $dealer, AdminAuditLogger $audit): RedirectResponse
    {
        $this->authorizeAdmin($request, 'dealers.manage');
        $dealer->update(['status' => 'archived']);
        $audit->record($request, 'dealer.archived', $dealer, $dealer);

        return back()->with('status', 'Dealer archived.');
    }

    public function restore(Request $request, Dealer $dealer, AdminAuditLogger $audit): RedirectResponse
    {
        $this->authorizeAdmin($request, 'dealers.manage');
        $dealer->update(['status' => 'active']);
        $audit->record($request, 'dealer.restored', $dealer, $dealer);

        return back()->with('status', 'Dealer restored.');
    }

    private function authorizeAdmin(Request $request, string $permission): void
    {
        abort_unless($request->user('admin')?->hasAdminPermission($permission), 403);
    }

    private function planOptions(): array
    {
        return Plan::query()->where('status', 'active')->orderBy('amount')->get()
            ->map(fn (Plan $plan): array => [
                'id' => $plan->getKey(),
                'name' => $plan->nickname ?: $plan->product,
                'amount' => $plan->amount,
                'currency' => strtoupper((string) $plan->currency),
                'interval' => $plan->interval,
            ])->all();
    }

    private function dealerRow(Dealer $dealer): array
    {
        return [
            'id' => $dealer->getKey(),
            'name' => $dealer->name,
            'email' => $dealer->email,
            'status' => $dealer->status,
            'users_count' => $dealer->users_count,
            'plan' => $dealer->subscription?->plan?->nickname ?: $dealer->subscription?->plan?->product,
            'subscription_status' => $dealer->subscription?->status,
            'edit_url' => route('admin.dealers.edit', $dealer),
        ];
    }

    private function dealerForm(Dealer $dealer): array
    {
        return [
            'id' => $dealer->getKey(),
            'name' => $dealer->name,
            'email' => $dealer->email,
            'contact_number' => $dealer->contact_number,
            'status' => $dealer->status,
            'currency' => $dealer->currency ?: 'EUR',
            'simi' => (bool) $dealer->simi,
            'sales_sheet' => (int) $dealer->sales_sheet,
            'monthly_value' => $dealer->monthly_value,
            'closed_pipeline_enabled' => (bool) $dealer->closed_pipeline_enabled,
            'health_check_enabled' => (bool) $dealer->health_check_enabled,
            'reply_to_name' => $dealer->reply_to_name,
            'reply_to_email' => $dealer->reply_to_email,
            'plan_id' => $dealer->subscription?->plan_id,
            'subscription_status' => $dealer->subscription?->status ?? 'active',
            'trial_end' => $dealer->subscription?->trial_end?->format('Y-m-d'),
            'period_start' => $dealer->subscription?->period_start?->format('Y-m-d'),
            'period_end' => $dealer->subscription?->period_end?->format('Y-m-d'),
            'subscription_notes' => $dealer->subscription?->notes,
            'users' => $dealer->users->map(fn ($user): array => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->permissions,
                'status' => $user->status,
                'impersonate_url' => route('admin.dealers.impersonate', [$dealer, $user]),
            ])->values()->all(),
        ];
    }
}
