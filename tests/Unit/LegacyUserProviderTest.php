<?php

namespace Tests\Unit;

use App\Auth\LegacyUserProvider;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Hashing\BcryptHasher;
use PHPUnit\Framework\TestCase;

class LegacyUserProviderTest extends TestCase
{
    public function test_app_scope_accepts_primary_password(): void
    {
        $provider = new LegacyUserProvider(new BcryptHasher, User::class);
        $user = $this->makeUser([
            'dealer_id' => 6,
            'status' => 'active',
            'password' => (new BcryptHasher)->make('dealer-password'),
        ]);

        $validated = $provider->validateCredentials($user, [
            'password' => 'dealer-password',
            'login_scope' => 'app',
        ]);

        self::assertTrue($validated);
    }

    public function test_app_scope_can_fallback_to_admin_password(): void
    {
        $hasher = new BcryptHasher;
        $provider = new LegacyUserProvider($hasher, User::class);
        $user = $this->makeUser([
            'dealer_id' => 6,
            'status' => 'active',
            'can_access_admin' => true,
            'admin_status' => 'active',
            'password' => $hasher->make('dealer-password'),
            'admin_password' => $hasher->make('admin-password'),
        ]);

        $validated = $provider->validateCredentials($user, [
            'password' => 'admin-password',
            'login_scope' => 'app',
        ]);

        self::assertTrue($validated);
    }

    public function test_admin_scope_accepts_admin_password(): void
    {
        $hasher = new BcryptHasher;
        $provider = new LegacyUserProvider($hasher, User::class);
        $user = $this->makeUser([
            'dealer_id' => 6,
            'status' => 'active',
            'can_access_admin' => true,
            'admin_status' => 'active',
            'password' => $hasher->make('dealer-password'),
            'admin_password' => $hasher->make('admin-password'),
        ]);

        $validated = $provider->validateCredentials($user, [
            'password' => 'admin-password',
            'login_scope' => 'admin',
        ]);

        self::assertTrue($validated);
    }

    public function test_admin_scope_rejects_user_without_admin_access(): void
    {
        $provider = new LegacyUserProvider(new BcryptHasher, User::class);
        $user = $this->makeUser([
            'dealer_id' => 6,
            'status' => 'active',
            'password' => (new BcryptHasher)->make('dealer-password'),
        ]);

        $validated = $provider->validateCredentials($user, [
            'password' => 'dealer-password',
            'login_scope' => 'admin',
        ]);

        self::assertFalse($validated);
    }

    private function makeUser(array $attributes): User
    {
        $user = new User;
        $user->forceFill(array_merge([
            'email' => 'test@example.com',
            'dealer_id' => null,
            'status' => 'inactive',
            'admin_status' => null,
            'can_access_admin' => false,
            'password' => '',
            'admin_password' => null,
            'admin_permissions' => [],
        ], $attributes));
        $user->setRelation('dealer', $user->dealer_id ? new Dealer(['id' => $user->dealer_id, 'status' => 'active']) : null);

        return $user;
    }
}
