<?php

namespace App\Http\Requests\Costs;

use App\Costs\CostCategory;
use App\ListViews\ListSorting;
use App\Models\Cost;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CostIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Cost::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(CostCategory::class)],
            'status' => ['nullable', 'in:active,archived'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('costs', ['name', 'newest', 'amount_high', 'amount_low'])],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ];
    }
}
