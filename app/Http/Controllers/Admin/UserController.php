<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class UserController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($request->user('admin')?->hasAdminPermission('dealers.view'), 403);
        $filters = $request->validate(['dealer_id' => ['nullable', 'integer', 'exists:dealers,id'], 'search' => ['nullable', 'string', 'max:100']]);
        $users = User::query()->with('dealer:id,name')->whereNotNull('dealer_id')
            ->addSelect(['last_vehicle_created' => DB::table('vehicles')->selectRaw('MAX(created_date)')->whereColumn('dealer_id', 'users.dealer_id')->whereRaw('LOWER(TRIM(added_by)) = LOWER(TRIM(users.name))'),
                'last_vehicle_logged' => DB::table('vehicle_logs')->selectRaw('MAX(date)')->whereColumn('dealer_id', 'users.dealer_id')->whereColumn('user_id', 'users.id')->where('event', 'created'),
                'last_job_card_created' => DB::table('job_cards')->selectRaw('MAX(created_date)')->whereColumn('dealer_id', 'users.dealer_id')->whereRaw('LOWER(TRIM(created_by)) = LOWER(TRIM(users.name))')->whereNotIn('created_by', ['', 'Import', 'System'])])
            ->when($filters['dealer_id'] ?? null, fn ($query, $id) => $query->where('dealer_id', $id))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->orderBy('name')->orderBy('id')->paginate(30)->withQueryString()
            ->through(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'dealer' => $user->dealer?->name, 'dealer_id' => $user->dealer_id, 'permissions' => $user->permissions,
                'last_vehicle_created' => max($user->last_vehicle_created ?? '', $user->last_vehicle_logged ?? '') ?: null, 'last_job_card_created' => $user->last_job_card_created,
                'role' => $user->type, 'status' => $user->status, 'last_login' => $user->date?->toIso8601String(),
                'login_age' => ! $user->date ? 'never' : ($user->date->lt(now()->subMonth()) ? 'month' : ($user->date->lt(now()->subWeek()) ? 'week' : 'recent'))]);

        return Inertia::render('Admin/Users/Index', ['users' => $users, 'filters' => $filters,
            'dealers' => Dealer::query()->orderBy('name')->get(['id', 'name'])]);
    }
}
