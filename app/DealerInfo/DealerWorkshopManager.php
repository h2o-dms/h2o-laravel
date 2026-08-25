<?php

namespace App\DealerInfo;

use App\Models\BreakPeriod;
use App\Models\Dealer;
use App\Models\OpeningTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class DealerWorkshopManager
{
    private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** @return array<string, array<string, array{open: float, closed: float}>> */
    public function openingWeeks(Dealer $dealer): array
    {
        $weeks = [];

        $dealer->openingTimes()
            ->where('status', 'active')
            ->whereNotNull('start')
            ->whereNotNull('end')
            ->orderBy('start')
            ->get(['start', 'end', 'type'])
            ->each(function (OpeningTime $event) use (&$weeks): void {
                $type = strtolower(trim((string) $event->type));

                if (! in_array($type, ['open', 'closed'], true)) {
                    return;
                }

                $start = CarbonImmutable::parse((string) $event->start, 'UTC');
                $end = CarbonImmutable::parse((string) $event->end, 'UTC');
                $week = $start->startOfWeek()->format('Y-m-d');
                $day = strtolower($start->format('D'));

                $weeks[$week] ??= $this->blankWeek();
                $weeks[$week][$day][$type] += max(0, round($start->diffInMinutes($end) / 60, 2));
            });

        ksort($weeks);

        return $weeks;
    }

    /** @return array<int, array{id: int, day: int, start_time: string, end_time: string}> */
    public function breaks(Dealer $dealer): array
    {
        return $dealer->breakPeriods()
            ->orderBy('day')
            ->orderBy('start_time')
            ->get(['id', 'day', 'start_time', 'end_time'])
            ->map(fn (BreakPeriod $period): array => [
                'id' => (int) $period->id,
                'day' => (int) $period->day,
                'start_time' => substr((string) $period->start_time, 0, 5),
                'end_time' => substr((string) $period->end_time, 0, 5),
            ])->all();
    }

    /** @param array<string, array{open: float|int|string, closed: float|int|string}> $hours */
    public function replaceWeek(Dealer $dealer, string $weekStartDate, array $hours, bool $carryOver): void
    {
        $weekStart = CarbonImmutable::createFromFormat('!Y-m-d', $weekStartDate, 'UTC');

        DB::transaction(function () use ($dealer, $weekStart, $hours, $carryOver): void {
            Dealer::query()->whereKey($dealer->getKey())->lockForUpdate()->firstOrFail();

            OpeningTime::query()
                ->where('dealer_id', $dealer->getKey())
                ->where('start', '>=', $weekStart->format('Y-m-d H:i:s'))
                ->where('start', '<', $weekStart->addWeek()->format('Y-m-d H:i:s'))
                ->delete();

            foreach (self::DAYS as $index => $day) {
                $date = $weekStart->addDays($index);
                $this->insertEvent($dealer, $date, 'Open', (float) $hours[$day]['open']);
                $this->insertEvent($dealer, $date, 'Closed', (float) $hours[$day]['closed']);
            }

            if ($carryOver) {
                $this->carryOpenHoursToYearEnd($dealer, $weekStart, $hours);
            }
        });
    }

    /** @param array<int, array{day: int, start_time: string, end_time: string}> $breaks */
    public function replaceBreaks(Dealer $dealer, array $breaks): void
    {
        DB::transaction(function () use ($dealer, $breaks): void {
            Dealer::query()->whereKey($dealer->getKey())->lockForUpdate()->firstOrFail();
            BreakPeriod::query()->where('dealer_id', $dealer->getKey())->delete();

            if ($breaks === []) {
                return;
            }

            BreakPeriod::query()->insert(array_map(fn (array $period): array => [
                'dealer_id' => $dealer->getKey(),
                'day' => $period['day'],
                'start_time' => $period['start_time'],
                'end_time' => $period['end_time'],
            ], $breaks));
        });
    }

    /** @param array<string, array{open: float|int|string, closed: float|int|string}> $hours */
    private function carryOpenHoursToYearEnd(Dealer $dealer, CarbonImmutable $weekStart, array $hours): void
    {
        $week = $weekStart->addWeek();
        $yearEnd = $weekStart->endOfYear();

        while ($week->lessThanOrEqualTo($yearEnd)) {
            foreach (self::DAYS as $index => $day) {
                $date = $week->addDays($index);

                if ($date->greaterThan($yearEnd)) {
                    continue;
                }

                OpeningTime::query()
                    ->where('dealer_id', $dealer->getKey())
                    ->whereRaw('LOWER(type) = ?', ['open'])
                    ->whereDate('start', $date->format('Y-m-d'))
                    ->delete();

                $this->insertEvent($dealer, $date, 'Open', (float) $hours[$day]['open']);
            }

            $week = $week->addWeek();
        }
    }

    private function insertEvent(Dealer $dealer, CarbonImmutable $date, string $type, float $hours): void
    {
        if ($hours <= 0) {
            return;
        }

        $start = $date->startOfDay();

        OpeningTime::query()->create([
            'dealer_id' => $dealer->getKey(),
            'title' => null,
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $start->addMinutes((int) round($hours * 60))->format('Y-m-d H:i:s'),
            'notes' => '',
            'color' => $type === 'Open' ? '#28a745' : '#dc3545',
            'group_id' => null,
            'type' => $type,
            'status' => 'active',
            'duration' => $hours,
            'date' => null,
            'repeat' => 'none',
        ]);
    }

    /** @return array<string, array{open: float, closed: float}> */
    private function blankWeek(): array
    {
        return array_fill_keys(self::DAYS, ['open' => 0.0, 'closed' => 0.0]);
    }
}
