<?php

namespace App\Http\Requests\Integrations;

use App\Integrations\DealerIntegrationSettings;
use App\Models\Integration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMotorcheckIntegrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('updateAny', Integration::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'username' => ['nullable', 'string', 'max:255', 'required_if:status,active'],
            'password' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('status') !== 'active' || filled($this->input('password'))) {
                    return;
                }

                $dealerId = (int) $this->user()->dealer_id;

                if (! app(DealerIntegrationSettings::class)->hasMotorcheckPassword($dealerId)) {
                    $validator->errors()->add('password', 'A password is required when enabling Motorcheck.');
                }
            },
        ];
    }
}
