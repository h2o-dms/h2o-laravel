<?php

namespace App\Users;

enum DealerUserRole: string
{
    case Administrator = 'administrator';
    case Accounts = 'accounts';
    case PartsAdvisor = 'parts advisor';
    case PartsManager = 'parts manager';
    case SalesExecutive = 'sales executive';
    case SalesManager = 'sales manager';
    case ServiceAdvisor = 'service advisor';
    case ServiceManager = 'service manager';
    case Technician = 'technician';
    case SuperAdmin = 'super admin';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
            self::Accounts => 'Accounts',
            self::PartsAdvisor => 'Parts Advisor',
            self::PartsManager => 'Parts Manager',
            self::SalesExecutive => 'Sales Executive',
            self::SalesManager => 'Sales Manager',
            self::ServiceAdvisor => 'Service Advisor',
            self::ServiceManager => 'Service Manager',
            self::Technician => 'Technician',
            self::SuperAdmin => 'Super Administrator',
        };
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function options(bool $includeSuperAdmin = false): array
    {
        return collect(self::cases())
            ->reject(fn (self $role): bool => ! $includeSuperAdmin && $role === self::SuperAdmin)
            ->map(fn (self $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
            ])
            ->values()
            ->all();
    }

    public static function labelFor(?string $value): string
    {
        return self::tryFrom(mb_strtolower(trim((string) $value)))?->label()
            ?? 'Not assigned';
    }
}
