<?php

namespace App\Parts;

use App\Models\Part;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

final class PartStockValuation
{
    public function record(Part $part, ?DateTimeInterface $recordedAt = null): void
    {
        DB::table('part_stock_values')->insertUsing(
            ['dealer_id', 'part_id', 'recorded_at', 'stock_value'],
            DB::table('parts')
                ->leftJoin('parts_extras', 'parts_extras.id', '=', 'parts.id')
                ->where('parts.id', $part->getKey())->where('parts.dealer_id', $part->dealer_id)
                ->selectRaw("parts.dealer_id, parts.id, ?, CASE WHEN parts.status = 'active' THEN COALESCE(parts.stock * parts_extras.cost_price, 0) ELSE 0 END", [
                    $recordedAt ?? now('UTC'),
                ]),
        );
    }

    public function summary(int $dealerId, ?string $date): array
    {
        $timezone = config('h2o.display_timezone');
        $history = DB::table('part_stock_values')->where('dealer_id', $dealerId);
        $first = (clone $history)->min('recorded_at');
        $availableFrom = $first ? CarbonImmutable::parse($first, 'UTC')->setTimezone($timezone)->toDateString() : null;
        $value = null;

        if ($date !== null && $availableFrom !== null && $date >= $availableFrom) {
            $cutoff = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone)->addDay()->utc();
            $latest = $history->where('recorded_at', '<', $cutoff)
                ->selectRaw('stock_value, ROW_NUMBER() OVER (PARTITION BY part_id ORDER BY recorded_at DESC, id DESC) AS valuation_order');
            $value = DB::query()->fromSub($latest, 'closing_values')->where('valuation_order', 1)
                ->selectRaw('ROUND(COALESCE(SUM(stock_value), 0), 2) AS total')->value('total');
        }

        return [
            'date' => $date,
            'today' => now($timezone)->toDateString(),
            'available_from' => $availableFrom,
            'value' => $value === null ? null : number_format((float) $value, 2, '.', ''),
        ];
    }
}
