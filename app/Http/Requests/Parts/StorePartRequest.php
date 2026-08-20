<?php

namespace App\Http\Requests\Parts;

use App\Models\Part;

final class StorePartRequest extends PartWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Part::class) ?? false;
    }
}
