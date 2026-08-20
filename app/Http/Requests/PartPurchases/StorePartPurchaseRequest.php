<?php

namespace App\Http\Requests\PartPurchases;

use App\Models\PartPurchase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePartPurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PartPurchase::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $lines = collect($this->input('lines', []))
            ->map(function (mixed $line): mixed {
                if (! is_array($line)) {
                    return $line;
                }

                return [
                    ...$line,
                    'additional_description' => trim((string) ($line['additional_description'] ?? '')),
                    'qty' => trim((string) ($line['qty'] ?? '')),
                    'unit_cost_net' => trim((string) ($line['unit_cost_net'] ?? '')),
                    'vat_rate' => trim((string) ($line['vat_rate'] ?? '')),
                ];
            })
            ->all();

        $this->merge([
            'supplier_reference' => trim((string) $this->input('supplier_reference')),
            'lines' => $lines,
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;

        return [
            'type' => ['required', Rule::in(['invoice', 'credit_note'])],
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('contacts', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->whereIn('status', ['active', 'contact'])
                    ->whereIn('type', ['supplier', 'both'])),
            ],
            'supplier_reference' => ['required', 'string', 'max:255'],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'credited_purchase_id' => [
                'nullable',
                'integer',
                Rule::exists('parts_purchases', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('type', 'invoice')
                    ->where('status', 'posted')),
            ],
            'xero_tracking' => ['present', 'array'],
            'xero_tracking.*.tracking_category_id' => ['nullable', 'string', 'max:255'],
            'xero_tracking.*.tracking_option_id' => ['nullable', 'string', 'max:255'],
            'xero_tracking.*.name' => ['nullable', 'string', 'max:255'],
            'xero_tracking.*.option' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:250'],
            'lines.*.part_id' => [
                'required',
                'integer',
                Rule::exists('parts', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')),
            ],
            'lines.*.qty' => ['required', 'decimal:0,3', 'min:0.001', 'max:999999999.999'],
            'lines.*.unit_cost_net' => ['required', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'lines.*.vat_rate' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'lines.*.additional_description' => ['nullable', 'string', 'max:1000'],
            'lines.*.credited_purchase_line_id' => [
                'nullable',
                'integer',
                Rule::exists('parts_purchases_lines', 'id'),
            ],
        ];
    }
}
