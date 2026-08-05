<?php

namespace App\Http\Requests\Contacts;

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
            'sort' => ['nullable', 'in:newest,oldest,name'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ];
    }
}
