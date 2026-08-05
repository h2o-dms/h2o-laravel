<?php

namespace App\Http\Requests\Leads;

use App\Models\Lead;

class UpdateLeadRequest extends LeadWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Lead::class) ?? false;
    }
}
