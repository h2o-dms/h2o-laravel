<?php

namespace App\Http\Requests\DealerInfo;

use App\Mail\DealerMailSender;
use App\Models\Dealer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateDealerInfoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $dealer = Dealer::query()->find($this->user()?->dealer_id);

        return $dealer && ($this->user()?->can('update', $dealer) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'contact_number' => trim((string) $this->input('contact_number')),
            'tan' => trim((string) $this->input('tan')),
            'tech_profile_data' => $this->boolean('tech_profile_data'),
            'ready_for_sale' => $this->boolean('ready_for_sale'),
            'stock_balance' => $this->boolean('stock_balance'),
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()->dealer_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('dealers', 'email')->ignore($dealerId)],
            'email_sender_mode' => ['sometimes', 'required', Rule::in(DealerMailSender::MODES)],
            'contact_number' => ['required', 'string', 'max:255'],
            'address' => ['required', 'array'],
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.town' => ['nullable', 'string', 'max:255'],
            'address.county' => ['nullable', 'string', 'max:255'],
            'address.postcode' => ['nullable', 'string', 'max:50'],
            'address.country' => ['nullable', 'string', 'max:100'],
            'multi_address' => ['nullable', 'array', 'max:20'],
            'multi_address.*.line_1' => ['nullable', 'string', 'max:255'],
            'multi_address.*.line_2' => ['nullable', 'string', 'max:255'],
            'multi_address.*.town' => ['nullable', 'string', 'max:255'],
            'multi_address.*.county' => ['nullable', 'string', 'max:255'],
            'multi_address.*.postcode' => ['nullable', 'string', 'max:50'],
            'multi_address.*.country' => ['nullable', 'string', 'max:100'],
            'multi_address.*.location' => ['nullable', 'string', 'max:255'],
            'multi_address.*.footer' => ['nullable', 'string', 'max:1800'],
            'multi_address.*.quote_footer' => ['nullable', 'string', 'max:1800'],
            'invoice_footer' => ['nullable', 'string', 'max:1800'],
            'quote_footer' => ['nullable', 'string', 'max:1800'],
            'price_check' => ['required', 'integer', 'min:0', 'max:3650'],
            'lifts' => ['required', 'integer', 'min:0', 'max:1000'],
            'ready_for_sale' => ['required', 'boolean'],
            'stock_balance' => ['required', 'boolean'],
            'currency' => ['required', Rule::in(['EUR', 'GBP', 'USD'])],
            'parts_depreciation' => ['required', 'array'],
            'parts_depreciation.*.days' => ['nullable', 'integer', 'min:0', 'max:36500'],
            'parts_depreciation.*.percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tan' => ['nullable', 'string', 'max:15'],
            'active_period_start' => ['nullable', 'date'],
            'active_period_end' => ['nullable', 'date', 'after_or_equal:active_period_start'],
            'part_sale_tolerance' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'tech_profile_data' => ['required', 'boolean'],
        ];
    }

    /** @param array<string, mixed> $address @return array<string, string> */
    public static function legacyAddress(array $address): array
    {
        return [
            'address line 1' => (string) ($address['line_1'] ?? ''),
            'address line 2' => (string) ($address['line_2'] ?? ''),
            'town' => (string) ($address['town'] ?? ''),
            'county' => (string) ($address['county'] ?? ''),
            'postcode' => (string) ($address['postcode'] ?? ''),
            'country' => (string) ($address['country'] ?? ''),
        ];
    }
}
