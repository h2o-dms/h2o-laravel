<?php

namespace App\Http\Requests\Integrations;

use App\Integrations\DealerIntegrationSettings;
use App\Models\Integration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateImapIntegrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('updateAny', Integration::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'host' => ['nullable', 'string', 'max:255', 'required_if:status,active'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'mailbox' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255', 'required_if:status,active'],
            'password' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('status') !== 'active' || filled($this->input('password'))) {
                    return;
                }

                if (! app(DealerIntegrationSettings::class)->hasImapPassword((int) $this->user()->dealer_id)) {
                    $validator->errors()->add('password', 'A password is required when enabling lead email imports.');
                }
            },
        ];
    }
}
