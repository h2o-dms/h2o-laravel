<?php

namespace App\Policies;

use App\Models\User;

final class JobCardPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission([
            'accounts',
            'parts advisor',
            'service advisor',
            'service manager',
        ]);
    }
}
