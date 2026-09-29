<?php

namespace App\Http\Requests\Profile;

use App\Support\AppLandingPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessApp() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->getKey())],
            'chat_email_notifications' => ['sometimes', 'boolean'],
            'landing_page' => ['required', Rule::in(collect(AppLandingPage::options($this->user()))->pluck('value')->all())],
            'favourites' => ['required', 'array', 'size:5'],
            'favourites.*.name' => ['nullable', 'string', 'max:255'],
            'favourites.*.url' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->input('favourites', []) as $index => $favourite) {
                $url = trim((string) ($favourite['url'] ?? ''));
                $name = trim((string) ($favourite['name'] ?? ''));

                if (($url === '') !== ($name === '')) {
                    $validator->errors()->add("favourites.{$index}.url", 'Enter both a name and URL, or leave both blank.');
                } elseif ($url !== '' && ! str_starts_with($url, '/') && ! filter_var($url, FILTER_VALIDATE_URL)) {
                    $validator->errors()->add("favourites.{$index}.url", 'Use a full URL or an app path beginning with /.');
                }
            }
        }];
    }
}
