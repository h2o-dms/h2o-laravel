<?php

namespace App\JobCards;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Legacy starts are TIMESTAMP (UTC in the dump), but ends are local DATETIME. */
final class LegacyTimeLogDates
{
    public function endUtc(string $localEnd): string
    {
        return CarbonImmutable::parse($localEnd, config('h2o.display_timezone', 'Europe/Dublin'))
            ->utc()->toDateTimeString();
    }

    /** Only normalize untouched imported intervals; retain their original end for auditing. */
    public function normalize(string $sourceTable): int
    {
        $count = 0;
        DB::table($sourceTable)->whereNotNull('timeEnd')->where('timeEnd', '!=', '0000-00-00 00:00:00')
            ->select(['timeId', 'timeStart', 'timeEnd', 'timeEvent', 'timeUser'])->orderBy('timeId')
            ->chunkById(500, function ($source) use (&$count): void {
                DB::transaction(function () use ($source, &$count): void {
                    $logs = DB::table('schedule_time_logs')->whereIn('id', $source->pluck('timeId'))
                        ->whereNull('legacy_end_local')->lockForUpdate()->get()->keyBy('id');
                    $ends = [];
                    $originals = [];
                    $bindings = [];
                    $originalBindings = [];
                    $ids = [];
                    foreach ($source as $original) {
                        $log = $logs->get($original->timeId);
                        if (! $log || $log->start !== $original->timeStart || $log->end !== $original->timeEnd
                            || (int) $log->job_card_id !== (int) $original->timeEvent || (int) $log->user_id !== (int) $original->timeUser) {
                            continue;
                        }
                        $ends[] = 'WHEN ? THEN ?';
                        $originals[] = 'WHEN ? THEN ?';
                        array_push($bindings, $log->id, $this->endUtc($original->timeEnd));
                        array_push($originalBindings, $log->id, $original->timeEnd);
                        $ids[] = $log->id;
                    }
                    if ($ids === []) {
                        return;
                    }
                    $count += DB::update('UPDATE schedule_time_logs SET `end` = CASE id '.implode(' ', $ends)
                        .' END, legacy_end_local = CASE id '.implode(' ', $originals).' END WHERE id IN ('
                        .implode(',', array_fill(0, count($ids), '?')).')', [...$bindings, ...$originalBindings, ...$ids]);
                });
            }, 'timeId');

        return $count;
    }
}
