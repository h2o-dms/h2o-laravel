<?php

namespace App\Http\Requests\VatRates;

use App\Models\VatType;

final class StoreVatRateRequest extends VatRateWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', VatType::class) ?? false;
    }
}
