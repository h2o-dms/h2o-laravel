<?php

namespace App\Reports;

enum ReportSection: string
{
    case Contacts = 'contacts';
    case JobCards = 'job cards';
    case Parts = 'parts';
    case SoldVehicles = 'sold vehicles';
    case Stock = 'stock';
    case StockNumber = 'stock number';
    case SalesDatabase = 'sales database';
    case AfterSalesDatabase = 'after sales database';
    case Attendance = 'attendance';
    case Tax = 'tax';

    public function label(): string
    {
        return match ($this) {
            self::Contacts => 'Contacts',
            self::JobCards => 'Job Cards',
            self::Parts => 'Parts',
            self::SoldVehicles => 'Sold Vehicles',
            self::Stock => 'Current Stock',
            self::StockNumber => 'Stock Number History',
            self::SalesDatabase => 'Sales Database',
            self::AfterSalesDatabase => 'After Sales Database',
            self::Attendance => 'Attendance',
            self::Tax => 'Tax',
        };
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(fn (self $section): array => [
            'value' => $section->value,
            'label' => $section->label(),
        ], self::cases());
    }
}
