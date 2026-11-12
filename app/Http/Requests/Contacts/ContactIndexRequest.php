<?php

namespace App\Http\Requests\Contacts;

use App\ListViews\ListSorting;
use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;

class ContactIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Contact::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:customer,supplier,both'],
            'inactivity' => ['nullable', 'in:review'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('contacts', ['newest', 'oldest', 'name'])],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ];
    }
}
