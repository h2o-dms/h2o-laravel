<?php

namespace App\Http\Requests\PaymentPartners;

use App\Models\PaymentPartner;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePaymentPartnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $partner = PaymentPartner::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->find($this->route('paymentPartner'));

        return $partner !== null
            && ($this->user()?->can('update', $partner) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'xero_contact_id' => trim((string) $this->input('xero_contact_id')),
        ]);
    }

    public function rules(): array
    {
        return [
            'supports_sales_finance' => ['required', 'boolean'],
            'supports_warranty_claims' => ['required', 'boolean'],
            'xero_contact_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, mixed> */
    public function partnerAttributes(): array
    {
        return [
            'supports_sales_finance' => $this->boolean('supports_sales_finance'),
            'supports_warranty_claims' => $this->boolean('supports_warranty_claims'),
            'xero_contact_id' => $this->validated('xero_contact_id') ?: null,
        ];
    }
}
