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

        foreach (XeroAccountCodes::DEFINITIONS as $key => $definition) {
            $rules["account_codes.{$key}"] = [($definition['optional'] ?? false) ? 'nullable' : 'required', 'string', 'max:50'];
        }

        return $rules;
    }
}
