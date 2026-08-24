<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Dealer;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($request->user('admin')?->hasAdminPermission(), 403);

        return Inertia::render('Admin/Dashboard', [
            'metrics' => [
                'active_dealers' => Dealer::query()->where('status', 'active')->count(),
                'operational_users' => User::query()->where('status', 'active')->whereNotNull('dealer_id')->count(),
                'active_subscriptions' => Subscription::query()->whereIn('status', ['trialing', 'active'])->count(),
                'subscriptions_attention' => Subscription::query()->whereIn('status', ['past_due', 'paused'])->count(),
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
