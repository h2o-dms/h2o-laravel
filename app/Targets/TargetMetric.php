<?php

namespace App\Targets;

enum TargetMetric: int
{
    case UnitsSold = 1;
    case AverageProfit = 2;
    case Turnover = 3;
    case HoursSold = 4;
    case LabourRate = 5;
    case PartsSoldPerHour = 6;

    public function label(): string
    {
        return match ($this) {
            self::UnitsSold => 'Units Sold',
            self::AverageProfit => 'Average Profit',
            self::Turnover => 'Turnover',
            self::HoursSold => 'Hours Sold',
            self::LabourRate => 'Labour Rate',
            self::PartsSoldPerHour => 'Parts Sold Per Hour',
        };
    }

    public function type(): string
    {
        return match ($this) {
            self::UnitsSold, self::AverageProfit, self::Turnover => 'sales',
            self::HoursSold, self::LabourRate, self::PartsSoldPerHour => 'service',
        };
    }

    public function typeLabel(): string
    {
        return match ($this->type()) {
            'sales' => 'Sales',
            'service' => 'Service',
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::UnitsSold, self::PartsSoldPerHour => 'units',
            self::AverageProfit, self::Turnover, self::LabourRate => 'currency',
            self::HoursSold => 'hours',
        };
    }

    public function calculation(): string
    {
        return match ($this) {
            self::AverageProfit, self::LabourRate, self::PartsSoldPerHour => 'mean',
            default => 'sum',
        };
    }

    public function metricKey(): string
    {
        return match ($this) {
            self::UnitsSold => 'units_sold',
            self::AverageProfit => 'avg_profit',
            self::Turnover => 'sales_revenue',
            self::HoursSold => 'hours_sold',
            self::LabourRate => 'labour_rate',
            self::PartsSoldPerHour => 'parts_per_hour',
        };
    }

    public function mustMatchBreakdowns(): bool
    {
        return match ($this) {
            self::UnitsSold, self::Turnover, self::HoursSold => true,
            default => false,
        };
    }

    /** @return array{id:int,name:string,type:string,type_label:string,unit:string,calculation:string,metric_key:string,must_match:bool} */
    public function data(): array
    {
        return [
            'id' => $this->value,
            'name' => $this->label(),
            'type' => $this->type(),
            'type_label' => $this->typeLabel(),
            'unit' => $this->unit(),
            'calculation' => $this->calculation(),
            'metric_key' => $this->metricKey(),
            'must_match' => $this->mustMatchBreakdowns(),
        ];
    }

    /** @return array<int, self> */
    public static function forType(string $type): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $metric): bool => $metric->type() === $type,
        ));
    }

    /** @return array<int, int> */
    public static function ids(): array
    {
        return array_map(static fn (self $metric): int => $metric->value, self::cases());
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function typeOptions(): array
    {
        return [
            ['value' => 'sales', 'label' => 'Sales'],
            ['value' => 'service', 'label' => 'Service'],
        ];
    }
}
