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
    case Efficiency = 7;
    case Productivity = 8;
    case Utilisation = 9;
    case CapacityUtilisation = 10;
    case CounterPartSales = 11;
    case FinanceSubsidyPerDeal = 12;
    case AverageDaysInStock = 13;
    case FinancePenetration = 14;
    case AverageRetailProfit = 15;
    case StockValue = 16;

    public function label(): string
    {
        return match ($this) {
            self::UnitsSold => 'Units Sold',
            self::AverageProfit => 'Average Profit',
            self::Turnover => 'Turnover',
            self::HoursSold => 'Hours Sold',
            self::LabourRate => 'Labour Rate',
            self::PartsSoldPerHour => 'Parts Sold Per Hour',
            self::Efficiency => 'Efficiency',
            self::Productivity => 'Productivity',
            self::Utilisation => 'Utilisation',
            self::CapacityUtilisation => 'Capacity Utilisation',
            self::CounterPartSales => 'Counter Part Sales',
            self::FinanceSubsidyPerDeal => 'Finance Subsidy Per Deal',
            self::AverageDaysInStock => 'Average Days In Stock',
            self::FinancePenetration => 'Finance Penetration',
            self::AverageRetailProfit => 'Average Retail Profit',
            self::StockValue => 'Stock Value',
        };
    }

    public function type(): string
    {
        return match ($this) {
            self::UnitsSold, self::AverageProfit, self::Turnover, self::FinanceSubsidyPerDeal,
            self::AverageDaysInStock, self::FinancePenetration, self::AverageRetailProfit => 'sales',
            self::StockValue => 'stock',
            default => 'service',
        };
    }

    public function typeLabel(): string
    {
        return match ($this->type()) {
            'sales' => 'Sales',
            'service' => 'Service',
            'stock' => 'Stock',
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::UnitsSold, self::PartsSoldPerHour => 'units',
            self::AverageProfit, self::Turnover, self::LabourRate, self::CounterPartSales,
            self::FinanceSubsidyPerDeal, self::AverageRetailProfit, self::StockValue => 'currency',
            self::HoursSold => 'hours',
            self::AverageDaysInStock => 'days',
            default => 'percentage',
        };
    }

    public function calculation(): string
    {
        return match ($this) {
            self::AverageProfit, self::LabourRate, self::PartsSoldPerHour, self::Efficiency,
            self::Productivity, self::Utilisation, self::CapacityUtilisation,
            self::FinanceSubsidyPerDeal, self::AverageDaysInStock, self::FinancePenetration,
            self::AverageRetailProfit, self::StockValue => 'mean',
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
            self::Efficiency => 'efficiency',
            self::Productivity => 'productivity',
            self::Utilisation => 'utilisation',
            self::CapacityUtilisation => 'capacity_utilisation',
            self::CounterPartSales => 'counter_part_sales',
            self::FinanceSubsidyPerDeal => 'finance_subsidy_per_unit',
            self::AverageDaysInStock => 'average_days_in_stock',
            self::FinancePenetration => 'finance_penetration',
            self::AverageRetailProfit => 'average_retail_profit',
            self::StockValue => 'stock_value',
        };
    }

    public function mustMatchBreakdowns(): bool
    {
        return match ($this) {
            self::UnitsSold, self::Turnover, self::HoursSold, self::CounterPartSales => true,
            default => false,
        };
    }

    /** @return array<int, string> */
    public function scopes(): array
    {
        return match ($this) {
            self::FinancePenetration, self::AverageRetailProfit, self::CounterPartSales => ['dealer'],
            self::Efficiency, self::Productivity, self::Utilisation, self::CapacityUtilisation => [
                'dealer',
                'technician',
            ],
            self::HoursSold, self::LabourRate, self::PartsSoldPerHour => [
                'dealer',
                'pipeline',
                'technician',
                'technician-pipeline',
            ],
            self::StockValue => ['dealer', 'category'],
            default => ['dealer', 'category', 'salesperson', 'salesperson-category'],
        };
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes(), true);
    }

    public function flipsProgress(): bool
    {
        return $this === self::AverageDaysInStock;
    }

    /** @return array{id:int,name:string,type:string,type_label:string,unit:string,calculation:string,metric_key:string,must_match:bool,flip:bool,scopes:array<int,string>} */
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
            'flip' => $this->flipsProgress(),
            'scopes' => $this->scopes(),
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
            ['value' => 'stock', 'label' => 'Stock'],
        ];
    }
}
