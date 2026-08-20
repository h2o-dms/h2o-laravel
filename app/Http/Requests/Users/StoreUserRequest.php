<?php

namespace App\Http\Requests\Users;

use App\Models\User;

final class StoreUserRequest extends UserWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }
}
