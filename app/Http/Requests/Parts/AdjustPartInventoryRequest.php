<?php

namespace App\Http\Requests\Parts;

use App\Models\Part;
use Illuminate\Foundation\Http\FormRequest;

final class AdjustPartInventoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'quantity' => trim((string) $this->input('quantity')),
            'reason' => trim((string) $this->input('reason')),
            'idempotency_token' => trim((string) $this->input('idempotency_token')),
        ]);
    }

    public function authorize(): bool
    {
        $part = Part::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->find($this->route('part'));

        return $part !== null
            && ($this->user()?->can('adjustInventory', $part) ?? false);
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'regex:/^[+-]?(?:0|[1-9]\d*)(?:\.\d{1,3})?$/', 'not_in:0,0.0,0.00,0.000'],
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_token' => ['required', 'uuid'],
        ];
    }
}
