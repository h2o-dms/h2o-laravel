<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

final class UpdateProfilePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->canAccessApp()
            && (! $user->password_reset_required || ! $this->session()->has('impersonator_admin_id'));
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $user = $this->user();
            $current = (string) $this->input('current_password');

            if (! Hash::check($current, (string) $user->password)
                && (! $user->admin_password || ! Hash::check($current, (string) $user->admin_password))) {
                $validator->errors()->add('current_password', 'The current password is incorrect.');
            }
        }];
    }
}
