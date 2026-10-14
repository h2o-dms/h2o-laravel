<?php

namespace App\Http\Requests\Users;

use App\ListViews\ListSorting;
use App\Models\User;
use App\Users\DealerUserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UserIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', User::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(DealerUserRole::class)],
            'access_level' => ['nullable', Rule::enum(DealerUserRole::class)],
            'status' => ['nullable', 'in:active,archived'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('users', ['name', 'newest', 'role', 'access_level'])],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ];
    }
}
