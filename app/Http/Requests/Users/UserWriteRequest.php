<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Users\DealerUserRole;
use App\Users\UserColourPalette;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class UserWriteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'operational_role' => mb_strtolower(trim((string) $this->input('operational_role'))),
            'access_level' => mb_strtolower(trim((string) $this->input('access_level'))),
            'colour' => strtoupper(trim((string) $this->input('colour'))),
            'pin' => trim((string) $this->input('pin')),
        ]);
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->managedUserId()),
            ],
            'operational_role' => ['required', Rule::enum(DealerUserRole::class)],
            'access_level' => ['required', Rule::enum(DealerUserRole::class)],
            'colour' => ['required', Rule::in(UserColourPalette::values())],
            'pin' => [
                'nullable',
                'regex:/^\d{4,8}$/',
                Rule::prohibitedIf(fn (): bool => $this->input('operational_role') !== DealerUserRole::Technician->value),
            ],
            'clear_pin' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $actor = $this->user();

            if ($actor === null) {
                return;
            }

            if (! $actor->isSuperAdmin()
                && ($this->input('operational_role') === DealerUserRole::SuperAdmin->value
                    || $this->input('access_level') === DealerUserRole::SuperAdmin->value)) {
                $validator->errors()->add('access_level', 'Only a super administrator can assign super administrator access.');
            }

            $managedUser = $this->managedUser();

            if ($managedUser === null || ! $actor->is($managedUser)) {
                return;
            }

            if ($managedUser->operationalRole() !== $this->input('operational_role')) {
                $validator->errors()->add('operational_role', 'Change your own company role from My Profile or through another administrator.');
            }

            if ($managedUser->accessLevel() !== $this->input('access_level')) {
                $validator->errors()->add('access_level', 'You cannot change your own access level.');
            }
        });
    }

    /** @return array<string, mixed> */
    public function userAttributes(): array
    {
        $data = $this->validated();

        return [
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'type' => $data['operational_role'],
            'permissions' => $data['access_level'],
            'colour' => $data['colour'],
        ];
    }

    public function shouldClearPin(): bool
    {
        return $this->boolean('clear_pin')
            || $this->validated('operational_role') !== DealerUserRole::Technician->value;
    }

    protected function managedUserId(): ?int
    {
        $user = $this->route('user');

        return is_numeric($user) ? (int) $user : null;
    }

    protected function managedUser(): ?User
    {
        $id = $this->managedUserId();

        if ($id === null) {
            return null;
        }

        return User::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->find($id);
    }
}
