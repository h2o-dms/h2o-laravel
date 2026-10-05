<?php

namespace App\Http\Requests\PartPurchases;

use App\Models\PartPurchase;
use App\Models\PartPurchaseLine;
use App\Parts\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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

                if (is_array($line['new_part'] ?? null)) {
                    foreach (['code', 'name'] as $field) {
                        if (is_string($line['new_part'][$field] ?? null)) {
                            $line['new_part'][$field] = trim($line['new_part'][$field]);
                        }
                    }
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
                'exclude_unless:type,credit_note',
                'required',
                'integer',
                Rule::exists('parts_purchases', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('supplier_id', (int) $this->input('supplier_id'))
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
                'required_without:lines.*.new_part',
                'nullable',
                'integer',
                Rule::exists('parts', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')),
            ],
            'lines.*.new_part' => ['nullable', 'prohibited_unless:type,invoice', 'array:code,name,retail_vat,service_vat'],
            'lines.*.new_part.code' => ['required_with:lines.*.new_part', 'string', 'max:255'],
            'lines.*.new_part.name' => ['required_with:lines.*.new_part', 'string', 'max:255'],
            'lines.*.new_part.retail_vat' => ['required_with:lines.*.new_part', 'decimal:0,2', 'between:0,100'],
            'lines.*.new_part.service_vat' => ['required_with:lines.*.new_part', 'decimal:0,2', 'between:0,100'],
            'lines.*.retail_price' => ['required_with:lines.*.new_part', 'nullable', 'prohibited_unless:type,invoice', 'decimal:0,2', 'between:0,99999999.99'],
            'lines.*.qty' => ['required', 'decimal:0,3', 'min:0.001', 'max:999999999.999'],
            'lines.*.unit_cost_net' => ['required', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'lines.*.vat_rate' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'lines.*.additional_description' => ['nullable', 'string', 'max:1000'],
            'lines.*.credited_purchase_line_id' => [
                'exclude_unless:type,credit_note',
                'required',
                'integer',
                Rule::exists('parts_purchases_lines', 'id')->where(fn ($query) => $query
                    ->where('purchase_id', (int) $this->input('credited_purchase_id'))),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()
                || $this->input('type') !== 'credit_note') {
                return;
            }

            $creditedPurchase = PartPurchase::query()
                ->forDealer((int) $this->user()?->dealer_id)
                ->where('supplier_id', $this->integer('supplier_id'))
                ->where('type', 'invoice')
                ->where('status', 'posted')
                ->find($this->integer('credited_purchase_id'));

            if ($creditedPurchase === null) {
                $validator->errors()->add(
                    'credited_purchase_id',
                    'Select a posted supplier invoice for this supplier.',
                );

                return;
            }

            $submittedLines = collect($this->input('lines'));
            $sourceLines = PartPurchaseLine::query()
                ->where('purchase_id', $creditedPurchase->getKey())
                ->whereIn(
                    'id',
                    $submittedLines->pluck('credited_purchase_line_id')->map(
                        static fn (mixed $id): int => (int) $id,
                    ),
                )
                ->get()
                ->keyBy('id');
            $requestedBySourceLine = [];
            $indexesBySourceLine = [];

            foreach ($submittedLines as $index => $lineData) {
                $sourceLineId = (int) $lineData['credited_purchase_line_id'];
                $sourceLine = $sourceLines->get($sourceLineId);

                if ($sourceLine === null
                    || (int) $sourceLine->part_id !== (int) $lineData['part_id']) {
                    $validator->errors()->add(
                        "lines.{$index}.credited_purchase_line_id",
                        'The selected source line does not belong to this supplier invoice.',
                    );

                    continue;
                }

                $requestedBySourceLine[$sourceLineId] = ($requestedBySourceLine[$sourceLineId] ?? 0)
                    + DecimalQuantity::thousandths((string) $lineData['qty']);
                $indexesBySourceLine[$sourceLineId][] = $index;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $alreadyCredited = PartPurchaseLine::query()
                ->whereIn('credited_purchase_line_id', array_keys($requestedBySourceLine))
                ->whereHas('purchase', fn ($query) => $query
                    ->where('type', 'credit_note')
                    ->where('status', 'posted'))
                ->get(['credited_purchase_line_id', 'qty'])
                ->groupBy('credited_purchase_line_id')
                ->map(fn ($lines): int => $lines->sum(
                    static fn (PartPurchaseLine $line): int => DecimalQuantity::thousandths($line->qty),
                ));

            foreach ($requestedBySourceLine as $sourceLineId => $requested) {
                $sourceQuantity = abs(DecimalQuantity::thousandths(
                    $sourceLines->get($sourceLineId)->qty,
                ));
                $remaining = $sourceQuantity - ($alreadyCredited->get($sourceLineId) ?? 0);

                if ($requested <= $remaining) {
                    continue;
                }

                foreach ($indexesBySourceLine[$sourceLineId] as $index) {
                    $validator->errors()->add(
                        "lines.{$index}.qty",
                        'The credit quantity exceeds the uncredited quantity on the supplier invoice.',
                    );
                }
            }
        });
    }
}
