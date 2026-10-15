<?php

namespace App\Reports;

use App\Analytics\DateRange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReportSql
{
    /** @return array{0:float|null,1:float} */
    public static function partDepreciation(array $settings, mixed $lastPurchase, float $stock, float $cost): array
    {
        if (! $lastPurchase || $stock <= 0) {
            return [null, 0.0];
        }
        $normalized = collect($settings)->mapWithKeys(function ($value, $key): array {
            $key = preg_replace('/([a-z])([A-Z])/', '$1 $2', (string) $key);
            $key = html_entity_decode($key, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return [trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($key))) => $value];
        });
        $days = Carbon::parse($lastPurchase)->diffInDays(now(config('h2o.display_timezone')));
        $periods = collect(range(1, 4))->map(fn (int $period): array => [
            'days' => (int) $normalized->get("days period {$period}", 0),
            'percentage' => (float) $normalized->get("percentage period {$period}", 0),
        ])->filter(fn (array $period): bool => $period['days'] > 0)->sortBy('days');
        $rate = (float) ($periods->first(fn (array $period): bool => $days < $period['days'])['percentage'] ?? 100);

        return [round($rate, 2), round($cost - ($cost * $rate / 100), 2)];
    }

    public static function hours(string $start, string $end, DateRange $range): string
    {
        $from = DB::getPdo()->quote($range->startUtc()->format('Y-m-d H:i:s.u'));
        $to = DB::getPdo()->quote($range->endUtc()->format('Y-m-d H:i:s.u'));
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "CASE WHEN {$start} IS NULL OR {$end} IS NULL THEN 0 ELSE ROUND(MAX(0,
                (julianday(MIN({$end}, {$to})) - julianday(MAX({$start}, {$from}))) * 24), 8) END";
        }

        return "CASE WHEN {$start} IS NULL OR {$end} IS NULL THEN 0 ELSE
            GREATEST(0, TIMESTAMPDIFF(MICROSECOND, GREATEST({$start}, {$from}), LEAST({$end}, {$to}))) / 3600000000 END";
    }
}
