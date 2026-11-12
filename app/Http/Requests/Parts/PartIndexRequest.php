<?php

namespace App\Http\Requests\Parts;

use App\ListViews\ListSorting;
use App\Models\Part;
use Illuminate\Foundation\Http\FormRequest;

final class PartIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Part::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,archived'],
            'stock' => ['nullable', 'in:in_stock,out_of_stock,negative'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('parts', ['code', 'description', 'stock_high', 'stock_low', 'recently_bought'])],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
            'valuation_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now(config('h2o.display_timezone'))->toDateString()],
        ];
    }
}
