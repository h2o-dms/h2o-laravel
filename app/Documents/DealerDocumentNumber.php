<?php

namespace App\Documents;

use App\Models\Dealer;
use App\Models\DocumentSequence;

final class DealerDocumentNumber
{
    public function next(int $dealerId, string $family): int
    {
        Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();

        $sequence = DocumentSequence::query()
            ->where('dealer_id', $dealerId)
            ->where('family', $family)
            ->lockForUpdate()
            ->first();

        if ($sequence === null) {
            $sequence = DocumentSequence::query()->create([
                'dealer_id' => $dealerId,
                'family' => $family,
                'next_number' => 1,
            ]);
        }

        $number = (int) $sequence->next_number;
        $sequence->update(['next_number' => $number + 1]);

        return $number;
    }
}
