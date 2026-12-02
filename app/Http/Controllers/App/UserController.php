<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ReorderTechniciansRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Requests\Users\UserIndexRequest;
use App\ListViews\ListingCounts;
use App\ListViews\ListViewManager;
use App\Models\User;
use App\Tenancy\DealerContext;
use App\Users\DealerUserRole;
use App\Users\Queries\UserIndexQuery;
use App\Users\UserColourPalette;
use App\Users\UserData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class UserController extends Controller
{
    public function index(
        UserIndexRequest $request,
        UserIndexQuery $query,
        ListViewManager $views,
    ): Response {
        $filters = $request->validated();
        $users = $query->get($filters);
        $actor = $request->user();

        $users->through(fn (User $user): array => UserData::forIndex($user, $actor));

        return Inertia::render('App/Users/Index', [
            'category_counts' => ListingCounts::group($query->query([...$filters, 'role' => '']), 'users.type'),
            'users' => $users,
            'roles' => DealerUserRole::options($actor->isSuperAdmin()),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'role' => $filters['role'] ?? '',
                'access_level' => $filters['access_level'] ?? '',
                'status' => $filters['status'] ?? 'active',
                'sort' => $filters['sort'] ?? 'name',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'summary' => $query->summary(),
            'list_view' => $views->forListing($actor, 'users'),
            'technicians_url' => route('app.users.technicians'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('App/Users/Form', [
            ...$this->formOptions(request()->user()),
            'mode' => 'create',
            'managed_user' => null,
            'action' => route('app.users.store'),
            'lock_access_fields' => false,
            'hours_url' => null,
            'actions' => [],
        ]);
    }

    public function completeOnboarding(DealerContext $dealerContext): RedirectResponse
    {
        Gate::authorize('create', User::class);
        $dealerContext->dealer()->update(['onboarding_pending' => false]);

        return back();
    }

    public function store(StoreUserRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $temporaryPassword = Str::random(20);
        $attributes = $request->userAttributes();

        $user = User::query()->create([
            ...$attributes,
            'dealer_id' => $dealerContext->id(),
            'password' => Hash::make($temporaryPassword),
            'password_reset_required' => true,
            'status' => 'active',
            'date' => now(),
            'pin' => $request->filled('pin') ? Hash::make((string) $request->input('pin')) : null,
            'display_order' => $attributes['type'] === DealerUserRole::Technician->value
                ? $this->nextTechnicianOrder()
                : null,
            'can_access_admin' => false,
            'admin_permissions' => [],
            'legacy_details' => [],
        ]);

        return redirect()
            ->route('app.users.edit', $user)
            ->with('status', 'User created successfully. Share the temporary password securely.')
            ->with('temporary_password', $temporaryPassword)
            ->with('temporary_password_for', $user->name);
    }

    public function edit(int $user): Response
    {
        $managedUser = $this->findUser($user);
        $actor = request()->user();

        Gate::authorize('view', $managedUser);

        return Inertia::render('App/Users/Form', [
            ...$this->formOptions($actor),
            'mode' => 'edit',
            'managed_user' => UserData::forForm($managedUser),
            'action' => route('app.users.update', $managedUser),
            'lock_access_fields' => $actor->is($managedUser),
            'hours_url' => $managedUser->operationalRole() === DealerUserRole::Technician->value
                ? route('app.users.hours.show', $managedUser)
                : null,
            'actions' => [
                'can_update' => Gate::allows('update', $managedUser),
                'archive_url' => Gate::allows('archive', $managedUser)
                    ? route('app.users.archive', $managedUser)
                    : null,
                'restore_url' => Gate::allows('restore', $managedUser)
                    ? route('app.users.restore', $managedUser)
                    : null,
                'reset_password_url' => Gate::allows('resetPassword', $managedUser)
                    ? route('app.users.reset-password', $managedUser)
                    : null,
            ],
        ]);
    }

    public function update(UpdateUserRequest $request, int $user): RedirectResponse
    {
        $managedUser = $this->findUser($user);
        $attributes = $request->userAttributes();

        if ($request->filled('pin')) {
            $attributes['pin'] = Hash::make((string) $request->input('pin'));
        } elseif ($request->shouldClearPin()) {
            $attributes['pin'] = null;
        }

        if ($attributes['type'] === DealerUserRole::Technician->value
            && is_null($managedUser->display_order)) {
            $attributes['display_order'] = $this->nextTechnicianOrder();
        } elseif ($attributes['type'] !== DealerUserRole::Technician->value) {
            $attributes['display_order'] = null;
        }

        $managedUser->update($attributes);

        return redirect()
            ->route('app.users.edit', $managedUser)
            ->with('status', 'User updated successfully.');
    }

    public function archive(int $user): RedirectResponse
    {
        $managedUser = $this->findUser($user);

        Gate::authorize('archive', $managedUser);

        $managedUser->update([
            'status' => 'archived',
            'archived_at' => now(),
            'archived_by_user_id' => request()->user()->getKey(),
        ]);

        return redirect()
            ->route('app.users.index', ['status' => 'archived'])
            ->with('status', 'User archived successfully.');
    }

    public function restore(int $user): RedirectResponse
    {
        $managedUser = $this->findUser($user);

        Gate::authorize('restore', $managedUser);

        $managedUser->update([
            'status' => 'active',
            'archived_at' => null,
            'archived_by_user_id' => null,
        ]);

        return redirect()
            ->route('app.users.edit', $managedUser)
            ->with('status', 'User restored successfully.');
    }

    public function resetPassword(int $user): RedirectResponse
    {
        $managedUser = $this->findUser($user);

        Gate::authorize('resetPassword', $managedUser);

        $temporaryPassword = Str::random(20);
        $managedUser->update([
            'password' => Hash::make($temporaryPassword),
            'password_reset_required' => true,
            'password_reset_at' => now(),
            'password_reset_by_user_id' => request()->user()->getKey(),
        ]);

        return redirect()
            ->route('app.users.edit', $managedUser)
            ->with('status', 'Password reset successfully. Share the temporary password securely.')
            ->with('temporary_password', $temporaryPassword)
            ->with('temporary_password_for', $managedUser->name);
    }

    public function technicians(): Response
    {
        Gate::authorize('reorderTechnicians', User::class);

        return Inertia::render('App/Users/Technicians', [
            'technicians' => User::query()
                ->forCurrentDealer()
                ->where('status', 'active')
                ->where('type', DealerUserRole::Technician->value)
                ->orderByRaw('display_order IS NULL')
                ->orderBy('display_order')
                ->orderBy('name')
                ->get()
                ->map(fn (User $user): array => [
                    'id' => (int) $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'colour' => $user->colour,
                    'has_pin' => filled($user->pin),
                    'edit_url' => route('app.users.edit', $user),
                ]),
            'action' => route('app.users.technicians.order'),
            'create_url' => route('app.users.create', ['role' => DealerUserRole::Technician->value]),
        ]);
    }

    public function reorderTechnicians(ReorderTechniciansRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            foreach ($request->validated('user_ids') as $order => $userId) {
                User::query()
                    ->forCurrentDealer()
                    ->where('status', 'active')
                    ->where('type', DealerUserRole::Technician->value)
                    ->whereKey($userId)
                    ->update(['display_order' => $order + 1]);
            }
        });

        return redirect()
            ->route('app.users.technicians')
            ->with('status', 'Technician order updated successfully.');
    }

    private function findUser(int $user): User
    {
        return User::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->findOrFail($user);
    }

    private function formOptions(User $actor): array
    {
        return [
            'roles' => DealerUserRole::options($actor->isSuperAdmin()),
            'colours' => UserColourPalette::values(),
        ];
    }

    private function nextTechnicianOrder(): int
    {
        return ((int) User::query()
            ->forCurrentDealer()
            ->where('type', DealerUserRole::Technician->value)
            ->max('display_order')) + 1;
    }
}
