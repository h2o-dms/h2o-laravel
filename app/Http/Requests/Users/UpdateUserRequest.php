<?php

namespace App\Http\Requests\Users;

final class UpdateUserRequest extends UserWriteRequest
{
    public function authorize(): bool
    {
        $managedUser = $this->managedUser();

        return $managedUser !== null
            && ($this->user()?->can('update', $managedUser) ?? false);
    }
}
