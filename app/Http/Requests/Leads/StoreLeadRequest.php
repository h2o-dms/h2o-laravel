<?php

namespace App\Http\Requests\Leads;

use App\Models\Lead;

class StoreLeadRequest extends LeadWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Lead::class) ?? false;
    }
}
