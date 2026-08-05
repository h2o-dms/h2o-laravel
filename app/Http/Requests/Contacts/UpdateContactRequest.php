<?php

namespace App\Http\Requests\Contacts;

use App\Models\Contact;

class UpdateContactRequest extends ContactWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Contact::class) ?? false;
    }
}
