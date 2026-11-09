<?php

namespace App\Http\Requests\Parts;

use App\CustomFields\DealerCustomFieldManager;
use App\Models\Part;
use App\Models\PartExtra;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class PartWriteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => mb_strtoupper(trim((string) $this->input('code'))),
            'name' => trim((string) $this->input('name')),
            'replacement_code' => mb_strtoupper(trim((string) $this->input('replacement_code'))),
            'bin_number' => trim((string) $this->input('bin_number')),
            'xero_purchase_code' => trim((string) $this->input('xero_purchase_code')),
            'xero_job_card_sales_code' => trim((string) $this->input('xero_job_card_sales_code')),
            'xero_counter_sales_code' => trim((string) $this->input('xero_counter_sales_code')),
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;

        return [
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::when(! Part::query()->forDealer($dealerId)->whereKey($this->partId())->whereRaw('UPPER(TRIM(code)) = ?', [$this->input('code')])->exists(), [Rule::unique('parts', 'code')
                    ->where(fn ($query) => $query
                        ->where('dealer_id', $dealerId)
                        ->where('status', 'active'))
                    ->ignore($this->partId())]),
            ],
            'name' => ['required', 'string', 'max:255'],
            'replacement_code' => ['nullable', 'string', 'max:255'],
            'bin_number' => ['nullable', 'string', 'max:255'],
            'cost_price' => ['required', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'price' => ['required', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'retail_vat' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'service_vat' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'xero_purchase_code' => ['nullable', 'string', 'max:255'],
            'xero_job_card_sales_code' => ['nullable', 'string', 'max:255'],
            'xero_counter_sales_code' => ['nullable', 'string', 'max:100'],
        ] + app(DealerCustomFieldManager::class)->rules((int) $this->user()->dealer_id, 'parts');
    }

    /** @return array<string, mixed> */
    public function partAttributes(): array
    {
        $data = $this->validated();

        return [
            'code' => $data['code'],
            'name' => $data['name'],
        ];
    }

    /** @return array<string, mixed> */
    public function extraAttributes(): array
    {
        $data = $this->validated();
        $priceCents = DecimalMoney::cents($data['price']);
        $retailVat = DecimalMoney::percentage(
            $priceCents,
            DecimalMoney::rateBasisPoints($data['retail_vat']),
        );

        return [
            'replacement_code' => $data['replacement_code'] ?: null,
            'bin_number' => $data['bin_number'] ?: null,
            'cost_price' => $data['cost_price'],
            'price' => $data['price'],
            'retail_vat' => $data['retail_vat'],
            'service_vat' => $data['service_vat'],
            'retail_price' => DecimalMoney::decimal($priceCents + $retailVat),
            'xero_p_code' => $data['xero_purchase_code'] ?: null,
            'xero_s_code' => $data['xero_job_card_sales_code'] ?: null,
            'xero_c_code' => $data['xero_counter_sales_code'] ?: null,
            'custom' => app(DealerCustomFieldManager::class)->mergeValues(
                (int) $this->user()->dealer_id,
                'parts',
                $this->existingCustomValues(),
                $data['custom_fields'] ?? [],
            ),
        ];
    }

    private function existingCustomValues(): array
    {
        $part = $this->route('part');

        return is_numeric($part)
            ? (PartExtra::query()->find((int) $part)?->custom ?? [])
            : [];
    }

    private function partId(): ?int
    {
        $part = $this->route('part');

        return is_numeric($part) ? (int) $part : null;
    }
}
