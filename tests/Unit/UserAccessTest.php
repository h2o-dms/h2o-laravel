<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserAccessTest extends TestCase
{
    public function test_app_access_requires_active_user_with_dealer_context(): void
    {
        $user = $this->makeUser([
            'dealer_id' => 6,
            'status' => 'active',
        ]);

        self::assertTrue($user->canAccessApp());
    }

    public function test_admin_access_requires_flag_and_active_admin_status(): void
    {
        $user = $this->makeUser([
            'can_access_admin' => true,
            'admin_status' => 'active',
        ]);

        self::assertTrue($user->canAccessAdmin());
    }

    public function test_operational_permissions_keep_legacy_admin_override(): void
    {
        $user = $this->makeUser([
            'dealer_id' => 6,
            'status' => 'active',
            'permissions' => 'administrator',
            'type' => 'sales executive',
        ]);

        self::assertTrue($user->hasOperationalPermission([]));
        self::assertTrue($user->hasOperationalPermission(['accounts']));
    }

    public function test_operational_role_and_access_level_stay_separate(): void
    {
        $user = $this->makeUser([
            'dealer_id' => 6,
            'status' => 'active',
            'permissions' => 'administrator',
            'type' => 'sales executive',
        ]);

        self::assertSame('sales executive', $user->operationalRole());
        self::assertSame('administrator', $user->accessLevel());
    }

    public function test_empty_admin_permission_list_keeps_legacy_open_admin_access(): void
    {
        $user = $this->makeUser([
            'can_access_admin' => true,
            'admin_status' => 'active',
            'admin_permissions' => [],
        ]);

        self::assertTrue($user->hasAdminPermission(['content.manage']));
    }

    private function makeUser(array $attributes): User
    {
        $user = new User;
        $user->forceFill(array_merge([
            'dealer_id' => null,
            'status' => 'inactive',
            'permissions' => null,
            'type' => null,
            'can_access_admin' => false,
            'admin_status' => null,
            'admin_permissions' => [],
        ], $attributes));

        return $user;
    }
}
