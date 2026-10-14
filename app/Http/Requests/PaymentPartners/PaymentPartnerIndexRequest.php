<?php

namespace App\Http\Requests\PaymentPartners;

use App\ListViews\ListSorting;
use App\Models\PaymentPartner;
use Illuminate\Foundation\Http\FormRequest;

final class PaymentPartnerIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', PaymentPartner::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'capability' => ['nullable', 'in:standard,sales_finance,warranty,both'],
            'xero' => ['nullable', 'in:linked,not_linked'],
            'status' => ['nullable', 'in:active,archived'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('payment_partners', ['name', 'newest', 'capability'])],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ];
    }
}
