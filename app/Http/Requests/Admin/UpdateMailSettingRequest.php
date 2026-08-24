<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMailSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->hasAdminPermission('mail.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'enabled' => $this->boolean('enabled'),
            'host' => trim((string) $this->input('host')),
            'username' => trim((string) $this->input('username')),
            'from_name' => trim((string) $this->input('from_name')),
            'from_address' => mb_strtolower(trim((string) $this->input('from_address'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'mailer' => ['required', Rule::in(['smtp'])],
            'host' => [Rule::requiredIf($this->boolean('enabled')), 'nullable', 'string', 'max:255'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'scheme' => ['nullable', Rule::in(['smtp', 'smtps'])],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:2000'],
            'from_name' => ['required', 'string', 'max:255'],
            'from_address' => ['required', 'email:rfc', 'max:255'],
        ];
    }
}
