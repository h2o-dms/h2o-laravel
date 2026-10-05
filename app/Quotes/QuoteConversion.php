<?php

namespace App\Quotes;

use App\Models\JobCard;
use App\Models\PartSale;
use App\Models\Quote;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Model;

final class QuoteConversion
{
    public static function target(Quote $quote): ?Model
    {
        if (! $quote->converted_id) {
            return null;
        }

        $query = match ($quote->converted_type) {
            'sale' => Sale::query()->whereNotIn('status', ['cancelled', 'deleted', 'credited']),
            'job' => JobCard::query()->whereNotIn('status', ['deleted', 'cancelled'])->where('archived', false),
            'parts' => PartSale::query()->where('document_type', 'invoice')->where('status', 'posted'),
            default => null,
        };

        return $query?->forDealer((int) $quote->dealer_id)->find($quote->converted_id);
    }
}
