<?php

namespace App\Http\Controllers\Admin;

use App\Admin\DealerUserActivity;
use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DealerUserActivityController extends Controller
{
    public function __invoke(Request $request, Dealer $dealer, DealerUserActivity $activity): Response
    {
        abort_unless($request->user('admin')?->hasAdminPermission('dealers.view'), 403);
        $request->merge([
            'from' => $request->query('from', now(config('h2o.display_timezone'))->startOfMonth()->toDateString()),
            'to' => $request->query('to', now(config('h2o.display_timezone'))->toDateString()),
        ]);
        $filters = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id' => ['nullable', 'integer', 'min:0'],
        ]);
        $userId = isset($filters['user_id']) ? (int) $filters['user_id'] : null;
        if ($userId > 0) {
            abort_unless(User::query()->where('dealer_id', $dealer->id)->whereKey($userId)->exists(), 404);
        }

        return Inertia::render('Admin/Dealers/Activity', [
            'dealer' => ['id' => $dealer->id, 'name' => $dealer->name],
            'filters' => [...$filters, 'user_id' => $userId],
            'activity' => $activity->build($dealer, $filters['from'], $filters['to'], $userId),
            'can_manage' => $request->user('admin')->hasAdminPermission('dealers.manage'),
        ]);
    }
}
