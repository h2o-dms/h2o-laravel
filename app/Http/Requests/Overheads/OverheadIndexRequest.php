<?php

namespace App\Http\Requests\Overheads;

use App\ListViews\ListSorting;
use App\Models\OverheadTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OverheadIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', OverheadTransaction::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(['invoice', 'credit_note'])],
            'transaction_type' => ['nullable', Rule::in(['purchase', 'sales'])],
            'xero' => ['nullable', Rule::in(['synced', 'not_synced', 'failed'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('overheads', ['newest', 'oldest', 'supplier', 'gross_high', 'gross_low'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
        ];
    }
}
