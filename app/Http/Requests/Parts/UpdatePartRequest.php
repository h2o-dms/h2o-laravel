<?php

namespace App\Http\Requests\Parts;

use App\Models\Part;

final class UpdatePartRequest extends PartWriteRequest
{
    public function authorize(): bool
    {
        $part = Part::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->find($this->route('part'));

        return $part !== null && ($this->user()?->can('update', $part) ?? false);
    }
}
