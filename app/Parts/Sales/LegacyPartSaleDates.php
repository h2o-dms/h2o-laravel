<?php

namespace App\Parts\Sales;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class LegacyPartSaleDates
{
    public function documentDate(string $utcTimestamp): string
    {
        return CarbonImmutable::parse($utcTimestamp, 'UTC')
            ->setTimezone(config('h2o.display_timezone', 'Europe/Dublin'))->toDateString();
    }

    /** Run before the imported UTC timestamp column is reduced to a date. */
    public function normalize(): void
    {
        DB::table('parts_sales')->select(['id', 'document_date'])->whereNotNull('document_date')
            ->chunkById(500, function ($sales): void {
                foreach ($sales as $sale) {
                    DB::table('parts_sales')->where('id', $sale->id)
                        ->update(['document_date' => $this->documentDate($sale->document_date)]);
                }
            });
    }
}
