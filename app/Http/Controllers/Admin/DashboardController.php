<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Dealer;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($request->user('admin')?->hasAdminPermission(), 403);
        $filters = $request->validate(['dealer_id' => ['nullable', 'integer', 'exists:dealers,id']]);
        $dealerId = isset($filters['dealer_id']) && Dealer::query()->whereKey($filters['dealer_id'])->where('status', 'active')->exists() ? (int) $filters['dealer_id'] : null;
        $users = User::query()->where('status', 'active')->whereHas('dealer', fn ($query) => $query->where('status', 'active'))
            ->when($dealerId, fn ($query) => $query->where('dealer_id', $dealerId));
        $expiry = "CASE WHEN s.status = 'trialing' THEN s.trial_end ELSE s.period_end END";
        $latest = DB::table('subscriptions')->selectRaw('dealer_id, MAX(id) id')->groupBy('dealer_id');
        $expiring = DB::table('dealers as d')->joinSub($latest, 'latest', 'latest.dealer_id', '=', 'd.id')
            ->join('subscriptions as s', 's.id', '=', 'latest.id')->leftJoin('plans as p', 'p.id', '=', 's.plan_id')
            ->where('d.status', 'active')->whereIn('s.status', ['trialing', 'active', 'past_due', 'paused'])
            ->when($dealerId, fn ($query) => $query->where('d.id', $dealerId))
            ->whereRaw("{$expiry} <= ?", [now()->addDays(60)->endOfDay()])->orderByRaw($expiry)
            ->get(['d.id', 'd.name', 'p.nickname as plan', DB::raw("{$expiry} expires_at")])
            ->map(fn ($row) => ['id' => $row->id, 'name' => $row->name, 'plan' => $row->plan,
                'expires_at' => Carbon::parse($row->expires_at)->toDateString(),
                'days' => (int) now()->startOfDay()->diffInDays(Carbon::parse($row->expires_at)->startOfDay(), false)]);

        $demoDealers = DB::table('dealers as d')->joinSub($latest, 'latest', 'latest.dealer_id', '=', 'd.id')
            ->join('subscriptions as s', 's.id', '=', 'latest.id')->join('plans as p', 'p.id', '=', 's.plan_id')
            ->where('d.status', 'active')->where('p.nickname', 'Drip - Trial')
            ->when($dealerId, fn ($query) => $query->where('d.id', $dealerId))->orderByRaw($expiry)
            ->get(['d.id', 'd.name', 's.period_start as started_at', DB::raw("{$expiry} expires_at")]);

        return Inertia::render('Admin/Dashboard', [
            'filters' => ['dealer_id' => $dealerId],
            'dealers' => Dealer::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'expiring_subscriptions' => $expiring,
            'demo_dealers' => $demoDealers,
            'metrics' => [
                'active_dealers' => Dealer::query()->where('status', 'active')->count(),
                'operational_users' => (clone $users)->count(),
                'weekly_users' => (clone $users)->where('date', '>=', now()->startOfWeek())->count(),
                'monthly_users' => (clone $users)->where('date', '>=', now()->startOfMonth())->count(),
                'monthly_income' => Dealer::query()->where('status', 'active')->when($dealerId, fn ($query) => $query->whereKey($dealerId))->sum('monthly_value'),
                'demo_dealers' => $demoDealers->count(),
                'active_subscriptions' => Subscription::query()->when($dealerId, fn ($query) => $query->where('dealer_id', $dealerId))->whereIn('status', ['trialing', 'active'])->count(),
                'subscriptions_attention' => Subscription::query()->when($dealerId, fn ($query) => $query->where('dealer_id', $dealerId))->whereIn('status', ['past_due', 'paused'])->count(),
            ],
            'can_create_dealer' => $request->user('admin')->hasAdminPermission('dealers.manage'),
            'recent_activity' => AdminAuditLog::query()->with(['actor', 'dealer'])->latest('created_at')->limit(10)->get()
                ->map(fn (AdminAuditLog $log): array => [
                    'id' => $log->getKey(),
                    'action' => $log->action,
                    'actor' => $log->actor?->admin_name ?: $log->actor?->name,
                    'dealer' => $log->dealer?->name,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->all(),
        ]);
    }
}
