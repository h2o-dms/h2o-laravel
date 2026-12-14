<?php

namespace App\Http\Requests\Leads;

use App\Leads\LeadSource;
use App\Leads\LeadStatus;
use App\ListViews\ListSorting;
use App\Models\Lead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeadIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Lead::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (in_array($this->input('status'), ['open', 'converted'], true)) {
            $this->merge(['status' => $this->input('status') === 'open' ? 'active' : 'closed']);
        }
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', ...array_column(LeadStatus::options(), 'value')])],
            'source' => ['nullable', Rule::in(array_column(LeadSource::options(), 'value'))],
            'salesperson_id' => ['nullable', 'integer', 'min:0'],
            'salesperson_ids' => ['sometimes', 'array', 'max:100'],
            'salesperson_ids.*' => ['integer', 'min:0', 'distinct'],
            'contact_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('leads', ['newest', 'oldest', 'name'])],
            'per_page' => ['nullable', 'integer', Rule::in([25, 50, 100])],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search', '')) ?: null,
            'status' => $this->validated('status', 'active'),
            'source' => $this->validated('source'),
            'salesperson_id' => $this->filled('salesperson_id') ? $this->integer('salesperson_id') : null,
            'salesperson_ids' => array_map('intval', $this->validated('salesperson_ids', [])),
            'contact_id' => $this->integer('contact_id') ?: null,
            'sort' => $this->validated('sort', 'newest'),
            'per_page' => $this->integer('per_page') ?: 25,
        ];
    }
}
