<?php

namespace App\Http\Requests\Contacts;

use App\Models\ContactDeposit;
use Illuminate\Foundation\Http\FormRequest;

final class StoreContactDepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ContactDeposit::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect($this->only(['note', 'cost_code', 'bank_code', 'bank_name']))
            ->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)->all());
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'note' => ['nullable', 'string', 'max:50'],
            'cost_code' => ['required', 'string', 'max:50'],
            'bank_code' => ['nullable', 'string', 'max:50'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'request_uuid' => ['required', 'uuid'],
            'received_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'],
            'send_to_xero' => ['sometimes', 'boolean'],
        ];
    }
}
