<?php

namespace App\Providers;

use App\Auth\LegacyUserProvider;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('legacy-users', function ($app, array $config): LegacyUserProvider {
            return new LegacyUserProvider($app['hash'], $config['model']);
        });

        Gate::define('access-app', fn (User $user): bool => $user->canAccessApp());
        Gate::define('access-admin', fn (User $user): bool => $user->canAccessAdmin());
        Gate::define('dealer.permission', fn (User $user, array|string $permissions = []): bool => $user->hasOperationalPermission($permissions));
        Gate::define('admin.permission', fn (User $user, array|string $permissions = []): bool => $user->hasAdminPermission($permissions));
    }
}
