<?php

namespace App\Http\Requests\PartSales;

use App\Models\PartSale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePartSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PartSale::class) ?? false;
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
                    'quantity' => trim((string) ($line['quantity'] ?? '')),
                    'unit_price_net' => trim((string) ($line['unit_price_net'] ?? '')),
                    'discount_rate' => trim((string) ($line['discount_rate'] ?? '0')),
                    'vat_rate' => trim((string) ($line['vat_rate'] ?? '')),
                ];
            })
            ->all();

        $this->merge([
            'reference' => trim((string) $this->input('reference')),
            'lines' => $lines,
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;
        $invoice = $this->input('type') === 'invoice';

        return [
            'type' => ['required', Rule::in(['invoice', 'credit_note'])],
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('contacts', 'id')->where(function ($query) use ($dealerId, $invoice): void {
                    $query->where('dealer_id', $dealerId)
                        ->whereIn('type', ['customer', 'both']);

                    if ($invoice) {
                        $query->whereIn('status', ['active', 'contact']);
                    }
                }),
            ],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:255'],
            'credited_sale_id' => [
                'required_if:type,credit_note',
                'nullable',
                'integer',
                Rule::exists('parts_sales', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('document_type', 'invoice')
                    ->where('status', 'posted')),
            ],
            'lines' => ['required', 'array', 'min:1', 'max:250'],
            'lines.*.part_id' => [
                'required',
                'integer',
                Rule::exists('parts', 'id')->where(function ($query) use ($dealerId, $invoice): void {
                    $query->where('dealer_id', $dealerId);

                    if ($invoice) {
                        $query->where('status', 'active');
                    }
                }),
            ],
            'lines.*.quantity' => ['required', 'decimal:0,3', 'min:0.001', 'max:999999999.999'],
            'lines.*.unit_price_net' => [Rule::requiredIf($invoice), 'nullable', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'lines.*.discount_rate' => [Rule::requiredIf($invoice), 'nullable', 'decimal:0,2', 'min:0', 'max:100'],
            'lines.*.vat_rate' => [
                Rule::requiredIf($invoice),
                'nullable',
                'decimal:0,2',
                'min:0',
                'max:100',
                ...($invoice ? [Rule::exists('vat_types', 'rate')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')
                    ->where('type', 'sales')
                    ->where('parts', true))] : []),
            ],
            'lines.*.additional_description' => ['nullable', 'string', 'max:1000'],
            'lines.*.credited_part_sale_line_id' => [
                'required_if:type,credit_note',
                'nullable',
                'integer',
                Rule::exists('parts_sales_lines', 'id'),
            ],
        ];
    }
}
