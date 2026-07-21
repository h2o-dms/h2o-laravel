<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class LegacyUserProvider extends EloquentUserProvider
{
    /**
     * @var array<int, string>
     */
    protected array $resolvedPasswordColumns = [];

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $credentials = Arr::except($credentials, ['password', 'remember', 'login_scope']);
        $credentials = array_filter(
            $credentials,
            static fn (mixed $value): bool => ! is_null($value) && $value !== ''
        );

        if ($credentials === []) {
            return null;
        }

        $query = $this->newModelQuery();

        foreach ($credentials as $key => $value) {
            if (is_array($value) || $value instanceof Arrayable) {
                $query->whereIn($key, $value);
            } else {
                $query->where($key, $value);
            }
        }

        return $query->first();
    }

    public function validateCredentials(UserContract $user, #[\SensitiveParameter] array $credentials)
    {
        $plain = $credentials['password'] ?? null;

        if (! is_string($plain) || $plain === '') {
            return false;
        }

        $scope = Str::lower((string) ($credentials['login_scope'] ?? 'app'));

        if (! $this->supportsScope($user, $scope)) {
            return false;
        }

        foreach ($this->passwordColumnsForScope($scope) as $column) {
            $hashed = $user->{$column} ?? null;

            if (! is_string($hashed) || trim($hashed) === '') {
                continue;
            }

            if ($this->hasher->check($plain, $hashed)) {
                $this->resolvedPasswordColumns[spl_object_id($user)] = $column;

                return true;
            }
        }

        return false;
    }

    public function rehashPasswordIfRequired(UserContract $user, #[\SensitiveParameter] array $credentials, bool $force = false)
    {
        $resolvedKey = spl_object_id($user);
        $column = $this->resolvedPasswordColumns[$resolvedKey] ?? $user->getAuthPasswordName();
        unset($this->resolvedPasswordColumns[$resolvedKey]);

        $hashed = $user->{$column} ?? null;

        if (! is_string($hashed) || $hashed === '') {
            return;
        }

        if (! $this->hasher->needsRehash($hashed) && ! $force) {
            return;
        }

        $user->forceFill([
            $column => $this->hasher->make((string) $credentials['password']),
        ])->save();
    }

    protected function supportsScope(UserContract $user, string $scope): bool
    {
        return match ($scope) {
            'admin' => method_exists($user, 'canAccessAdmin') && $user->canAccessAdmin(),
            default => method_exists($user, 'canAccessApp') && $user->canAccessApp(),
        };
    }

    /**
     * @return array<int, string>
     */
    protected function passwordColumnsForScope(string $scope): array
    {
        return match ($scope) {
            'admin' => ['admin_password', 'password'],
            default => ['password', 'admin_password'],
        };
    }
}
