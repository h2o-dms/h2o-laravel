<?php

namespace App\Http\Requests\Integrations;

use App\Integrations\XeroAccountCodes;
use App\Models\Integration;
use Illuminate\Foundation\Http\FormRequest;

class UpdateXeroIntegrationRequest extends FormRequest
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
        $rules = [
            'tenant' => ['required', 'string', 'max:100'],
            'account_codes' => ['required', 'array'],
        ];

        foreach (array_keys(XeroAccountCodes::DEFINITIONS) as $key) {
            $rules["account_codes.{$key}"] = ['required', 'string', 'max:100'];
        }

        return $rules;
    }
}
