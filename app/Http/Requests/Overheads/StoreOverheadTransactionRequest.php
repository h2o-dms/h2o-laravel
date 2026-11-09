<?php

namespace App\Http\Requests\Overheads;

use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Dealer;
use App\Models\OverheadTransaction;
use App\Models\OverheadTransactionLine;
use App\Parts\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

final class StoreOverheadTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', OverheadTransaction::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reference' => trim((string) $this->input('reference')),
            'lines' => collect($this->input('lines', []))->map(function (mixed $line): mixed {
                if (! is_array($line)) {
                    return $line;
                }

                return [
                    ...$line,
                    'description' => trim((string) ($line['description'] ?? '')),
                    'quantity' => trim((string) ($line['quantity'] ?? '')),
                    'unit_amount_net' => trim((string) ($line['unit_amount_net'] ?? '')),
                ];
            })->all(),
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;

        return [
            'type' => ['required', Rule::in(['invoice', 'credit_note'])],
            'transaction_type' => ['sometimes', 'required', Rule::in(['purchase', 'sales'])],
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('contacts', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->whereIn('status', ['active', 'contact'])
                    ->whereIn('type', [$this->input('transaction_type') === 'sales' ? 'customer' : 'supplier', 'both'])),
            ],
            'reference' => ['required', 'string', 'max:255'],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'credited_transaction_id' => [
                'exclude_unless:type,credit_note',
                'required',
                'integer',
                Rule::exists('overheads_transactions', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('transaction_type', $this->input('transaction_type', 'purchase'))->where('contact_id', (int) $this->input('supplier_id'))
                    ->where('document_type', 'invoice')
                    ->where('status', 'posted')),
            ],
            'xero_tracking' => ['sometimes', 'array'],
            'xero_tracking.*.tracking_category_id' => ['nullable', 'string', 'max:255'],
            'xero_tracking.*.tracking_option_id' => ['nullable', 'string', 'max:255'],
            'xero_tracking.*.name' => ['nullable', 'string', 'max:255'],
            'xero_tracking.*.option' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:250'],
            'lines.*.overhead_id' => [
                'required',
                'integer',
                Rule::exists('costs', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->whereIn('category_key', ['overhead', 'transactions'])
                    ->when(
                        $this->input('type') !== 'credit_note',
                        fn ($query) => $query->where('status', 'active'),
                    )),
            ],
            'lines.*.description' => ['nullable', 'string', 'max:2000'],
            'lines.*.quantity' => ['required', 'decimal:0,3', 'min:0.001', 'max:999999999.999'],
            'lines.*.unit_amount_net' => ['required_unless:type,credit_note', 'nullable', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'lines.*.vat_type_id' => [
                'required_unless:type,credit_note',
                'nullable',
                'integer',
                Rule::exists('vat_types', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->whereIn('type', ['overheads', 'transactions'])
                    ->where('status', 'active')),
            ],
            'lines.*.credited_transaction_line_id' => [
                'exclude_unless:type,credit_note',
                'required',
                'integer',
                Rule::exists('overheads_transactions_lines', 'id')->where(fn ($query) => $query
                    ->where('transaction_id', (int) $this->input('credited_transaction_id'))),
            ],
            'documents' => ['nullable', 'array', 'max:10'],
            'vehicle_allocations' => ['sometimes', 'array', 'max:100'],
            'vehicle_allocations.*.vehicle_id' => ['required', 'integer', Rule::exists('vehicles', 'id')->where('dealer_id', $dealerId)],
            'vehicle_allocations.*.cost_id' => ['required', 'integer', Rule::exists('costs', 'id')->where(fn ($query) => $query->where('dealer_id', $dealerId)->where('status', 'active')->whereIn('category_key', ['service_aftersales', 'reconditioning', 'administration']))],
            'vehicle_allocations.*.vat_type_id' => ['required', 'integer', Rule::exists('vat_types', 'id')->where(fn ($query) => $query->where('dealer_id', $dealerId)->where('status', 'active')->whereIn('type', ['overheads', 'transactions']))],
            'vehicle_allocations.*.net_amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'documents.*' => ['required', File::types(['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx'])->max('25mb')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateActivePeriod($validator);

            if ($this->input('type') === FinancialDocumentType::CreditNote->value) {
                $this->validateCreditQuantities($validator);
            }
        });
    }

    private function validateActivePeriod(Validator $validator): void
    {
        $dealer = Dealer::query()->find($this->user()?->dealer_id);
        $date = $this->date('document_date');

        if ($date && $dealer?->active_period_start && $date->lt($dealer->active_period_start)) {
            $validator->errors()->add('document_date', 'The document date is before the dealer active accounting period.');
        }

        if ($date && $dealer?->active_period_end && $date->gt($dealer->active_period_end)) {
            $validator->errors()->add('document_date', 'The document date is after the dealer active accounting period.');
        }
    }

    private function validateCreditQuantities(Validator $validator): void
    {
        $source = OverheadTransaction::query()
            ->forDealer((int) $this->user()?->dealer_id)
            ->where('document_type', FinancialDocumentType::Invoice->value)
            ->where('status', 'posted')
            ->where('transaction_type', $this->input('transaction_type', 'purchase'))->where('contact_id', $this->integer('supplier_id'))
            ->find($this->integer('credited_transaction_id'));

        if ($source === null) {
            $validator->errors()->add('credited_transaction_id', 'Select a posted overhead invoice for this supplier.');

            return;
        }

        $submitted = collect($this->input('lines'));
        $sourceLines = OverheadTransactionLine::query()
            ->where('transaction_id', $source->getKey())
            ->whereIn('id', $submitted->pluck('credited_transaction_line_id'))
            ->get()
            ->keyBy('id');
        $requested = [];
        $indexes = [];

        foreach ($submitted as $index => $lineData) {
            $sourceLineId = (int) $lineData['credited_transaction_line_id'];
            $sourceLine = $sourceLines->get($sourceLineId);

            if ($sourceLine === null || (int) $sourceLine->overhead_id !== (int) $lineData['overhead_id']) {
                $validator->errors()->add("lines.{$index}.credited_transaction_line_id", 'The source line does not belong to this overhead invoice.');

                continue;
            }

            $requested[$sourceLineId] = ($requested[$sourceLineId] ?? 0)
                + DecimalQuantity::thousandths((string) $lineData['quantity']);
            $indexes[$sourceLineId][] = $index;
        }

        $credited = OverheadTransactionLine::query()
            ->whereIn('credited_transaction_line_id', array_keys($requested))
            ->whereHas('transaction', fn ($query) => $query
                ->where('document_type', FinancialDocumentType::CreditNote->value)
                ->where('status', 'posted'))
            ->get(['credited_transaction_line_id', 'qty'])
            ->groupBy('credited_transaction_line_id')
            ->map(fn ($lines): int => $lines->sum(
                static fn (OverheadTransactionLine $line): int => DecimalQuantity::thousandths($line->qty),
            ));

        foreach ($requested as $sourceLineId => $quantity) {
            $available = abs(DecimalQuantity::thousandths($sourceLines->get($sourceLineId)->qty))
                - ($credited->get($sourceLineId) ?? 0);

            if ($quantity <= $available) {
                continue;
            }

            foreach ($indexes[$sourceLineId] as $index) {
                $validator->errors()->add("lines.{$index}.quantity", 'The credit quantity exceeds the uncredited quantity on the overhead invoice.');
            }
        }
    }
}
