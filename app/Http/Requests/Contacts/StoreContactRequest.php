<?php

namespace App\Http\Requests\Contacts;

use App\Models\Contact;

class StoreContactRequest extends ContactWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Contact::class) ?? false;
    }
}
