<?php

namespace App\Users;

use App\Models\User;

final class UserData
{
    /** @return array<string, mixed> */
    public static function forIndex(User $user, User $actor): array
    {
        $status = self::status($user);

        return [
            'id' => (int) $user->getKey(),
            'user' => $user->name,
            'name' => $user->name,
            'email' => $user->email,
            'operational_role' => $user->operationalRole(),
            'operational_role_label' => DealerUserRole::labelFor($user->operationalRole()),
            'access_level' => $user->accessLevel(),
            'access_level_label' => DealerUserRole::labelFor($user->accessLevel()),
            'status' => $status,
            'status_label' => $status === 'active' ? 'Active' : 'Archived',
            'pin' => filled($user->pin) ? 'Configured' : 'Not configured',
            'admin_access' => $user->canAccessAdmin(),
            'display_order' => $user->display_order,
            'created_at' => ($user->created_at ?? $user->date)?->toIso8601String(),
            'custom_fields' => [],
            'edit_url' => $actor->can('view', $user)
                ? route('app.users.edit', $user)
                : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function forForm(User $user): array
    {
        return [
            'id' => (int) $user->getKey(),
            'first_name' => $user->first_name ?: self::firstName($user->name),
            'last_name' => $user->last_name ?: self::lastName($user->name),
            'email' => $user->email,
            'operational_role' => $user->operationalRole(),
            'access_level' => $user->accessLevel(),
            'colour' => $user->colour ?: UserColourPalette::values()[1],
            'status' => self::status($user),
            'has_pin' => filled($user->pin),
            'can_access_admin' => $user->canAccessAdmin(),
        ];
    }

    private static function status(User $user): string
    {
        return mb_strtolower(trim((string) $user->status)) === 'active'
            ? 'active'
            : 'archived';
    }

    private static function firstName(string $name): string
    {
        return str($name)->squish()->before(' ')->toString();
    }

    private static function lastName(string $name): string
    {
        $name = str($name)->squish()->toString();

        return str_contains($name, ' ')
            ? str($name)->after(' ')->toString()
            : '';
    }
}
