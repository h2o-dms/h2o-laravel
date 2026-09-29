<?php

namespace App\Analytics;

use Carbon\CarbonImmutable;

final readonly class DateRange
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $timezone,
    ) {}

    public static function make(?string $from = null, ?string $to = null, ?string $timezone = null): self
    {
        $timezone ??= config('h2o.display_timezone', 'Europe/Dublin');
        $today = CarbonImmutable::now($timezone);
        $fromDate = filled($from)
            ? CarbonImmutable::createFromFormat('Y-m-d', $from, $timezone)->startOfDay()
            : $today->startOfYear();
        $defaultTo = $today->month === 1
            ? $today
            : $today->subMonth()->endOfMonth();
        $toDate = filled($to)
            ? CarbonImmutable::createFromFormat('Y-m-d', $to, $timezone)->endOfDay()
            : $defaultTo->endOfDay();

        return new self($fromDate, $toDate, $timezone);
    }

    public function startUtc(): CarbonImmutable
    {
        return $this->from->utc();
    }

    public function endUtc(): CarbonImmutable
    {
        return $this->to->utc();
    }

    public function previousPeriod(): self
    {
        $days = (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;
        $to = $this->from->subDay()->endOfDay();

        return new self($to->subDays($days - 1)->startOfDay(), $to, $this->timezone);
    }

    public function previousYear(): self
    {
        return new self(
            $this->from->subYearNoOverflow(),
            $this->to->subYearNoOverflow(),
            $this->timezone,
        );
    }

    /** @return array{from:string,to:string,label:string,timezone:string} */
    public function data(): array
    {
        return [
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'label' => $this->from->format('j M Y').' - '.$this->to->format('j M Y'),
            'timezone' => $this->timezone,
        ];
    }
}
