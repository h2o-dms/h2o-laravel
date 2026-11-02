<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class UserController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($request->user('admin')?->hasAdminPermission('dealers.view'), 403);
        $filters = $request->validate(['dealer_id' => ['nullable', 'integer', 'exists:dealers,id'], 'search' => ['nullable', 'string', 'max:100']]);
        $users = User::query()->with('dealer:id,name')->whereNotNull('dealer_id')
            ->when($filters['dealer_id'] ?? null, fn ($query, $id) => $query->where('dealer_id', $id))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->orderBy('name')->orderBy('id')->paginate(30)->withQueryString()
            ->through(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'dealer' => $user->dealer?->name, 'dealer_id' => $user->dealer_id, 'permissions' => $user->permissions,
                'role' => $user->type, 'status' => $user->status, 'last_login' => $user->date?->toIso8601String(),
                'login_age' => ! $user->date ? 'never' : ($user->date->lt(now()->subMonth()) ? 'month' : ($user->date->lt(now()->subWeek()) ? 'week' : 'recent'))]);

        return Inertia::render('Admin/Users/Index', ['users' => $users, 'filters' => $filters,
            'dealers' => Dealer::query()->orderBy('name')->get(['id', 'name'])]);
    }
}
