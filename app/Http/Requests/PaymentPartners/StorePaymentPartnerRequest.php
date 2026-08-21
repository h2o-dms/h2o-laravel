<?php

namespace App\Http\Requests\PaymentPartners;

use App\Models\PaymentPartner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePaymentPartnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PaymentPartner::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => trim((string) $this->input('email')),
            'phone_number' => trim((string) $this->input('phone_number')),
            'xero_contact_id' => trim((string) $this->input('xero_contact_id')),
            'address' => collect($this->input('address', []))
                ->map(fn (mixed $value): string => trim((string) $value))
                ->all(),
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('payment_partners', 'name')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')),
            ],
            'email' => ['nullable', 'email:rfc', 'max:100'],
            'phone_number' => ['nullable', 'string', 'max:100'],
            'address' => ['present', 'array'],
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.town' => ['nullable', 'string', 'max:100'],
            'address.county' => ['nullable', 'string', 'max:100'],
            'address.postcode' => ['nullable', 'string', 'max:30'],
            'address.country' => ['nullable', 'string', 'max:100'],
            'supports_sales_finance' => ['required', 'boolean'],
            'supports_warranty_claims' => ['required', 'boolean'],
            'xero_contact_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, mixed> */
    public function partnerAttributes(): array
    {
        return [
            'name' => $this->validated('name'),
            'email' => $this->validated('email') ?: null,
            'phone_number' => $this->validated('phone_number') ?: null,
            'address' => $this->validated('address'),
            'supports_sales_finance' => $this->boolean('supports_sales_finance'),
            'supports_warranty_claims' => $this->boolean('supports_warranty_claims'),
            'xero_contact_id' => $this->validated('xero_contact_id') ?: null,
        ];
    }
}
