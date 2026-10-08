<?php

namespace App\JobCards;

use Illuminate\Support\Facades\DB;

final class LegacyJobCardLineTypes
{
    public function preserve(string $sourceDatabase): int
    {
        $source = DB::connection()->getQueryGrammar()->wrapTable($sourceDatabase.'.sys_dealer_job_cards_lines');

        // Preserve reporting semantics even when import sanitation infers a type for editing.
        return DB::update("UPDATE job_cards_lines AS line
            INNER JOIN {$source} AS original ON original.lineId = line.id
                AND original.lineJobcard = line.job_card_id AND original.lineLink = line.item_id
                AND original.lineQTY = line.qty AND original.lineTotal = line.total
            SET line.legacy_item_type = COALESCE(original.lineType, '')
            WHERE line.legacy_item_type IS NULL AND TRIM(COALESCE(original.lineType, '')) = ''");
    }
}
