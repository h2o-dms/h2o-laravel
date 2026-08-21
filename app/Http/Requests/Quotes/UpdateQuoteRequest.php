<?php

namespace App\Http\Requests\Quotes;

use App\Models\Quote;

final class UpdateQuoteRequest extends StoreQuoteRequest
{
    public function authorize(): bool
    {
        $quote = Quote::query()->find($this->route('quote'));

        return $quote !== null && ($this->user()?->can('update', $quote) ?? false);
    }
}
