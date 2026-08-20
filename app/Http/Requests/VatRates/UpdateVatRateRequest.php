<?php

namespace App\Http\Requests\VatRates;

final class UpdateVatRateRequest extends VatRateWriteRequest
{
    public function authorize(): bool
    {
        $vatRate = $this->managedVatRate();

        return $vatRate !== null
            && ($this->user()?->can('update', $vatRate) ?? false);
    }
}
