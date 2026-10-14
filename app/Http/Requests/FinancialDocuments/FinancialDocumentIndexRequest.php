<?php

namespace App\Http\Requests\FinancialDocuments;

use App\ListViews\ListSorting;
use App\Models\FinancialDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FinancialDocumentIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', FinancialDocument::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'category' => ['nullable', Rule::in([
                'documents', 'vehicles', 'services', 'part_sales', 'part_purchases', 'lead_quotes',
            ])],
            'search' => ['nullable', 'string', 'max:255'],
            'direction' => ['nullable', Rule::in(['receivable', 'payable'])],
            'type' => ['nullable', Rule::in(['invoice', 'credit_note', 'quote'])],
            'source' => ['nullable', Rule::in([
                'part_sale', 'part_purchase', 'overhead', 'vehicle_sale', 'vehicle_sale_credit_note',
                'job_card', 'job_card_credit_note', 'vehicle_supplier_credit_note',
            ])],
            'xero' => ['nullable', Rule::in(['synced', 'not_synced', 'failed', 'unknown'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule($this->input('category', 'documents') === 'documents' ? 'financial_documents' : 'invoice_sources', ['newest', 'oldest', 'counterparty', 'gross_high', 'gross_low'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
        ];
    }
}
