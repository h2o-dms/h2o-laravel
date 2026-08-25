<?php

namespace App\Vehicles;

enum VehicleStatus: string
{
    case Stock = 'stock';
    case TradeIn = 'tradein';
    case AwaitingInvoice = 'awaiting invoice';
    case AwaitingApproval = 'awaiting approval';
    case Sold = 'sold';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Stock => 'In stock',
            self::TradeIn => 'Trade in',
            self::AwaitingInvoice => 'Awaiting invoice',
            self::AwaitingApproval => 'Awaiting approval',
            self::Sold => 'Sold',
            self::Archived => 'Archived',
        };
    }

    /** @return array<int, string> */
    public static function activeValues(): array
    {
        return [
            self::Stock->value,
            self::AwaitingInvoice->value,
            self::AwaitingApproval->value,
        ];
    }

    /** @return array<int, string> */
    public static function inventoryCycleValues(): array
    {
        return [...self::activeValues(), self::TradeIn->value];
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function stockFilterOptions(): array
    {
        return collect([
            self::Stock,
            self::AwaitingInvoice,
            self::AwaitingApproval,
            self::Archived,
        ])->map(fn (self $status): array => [
            'value' => $status->value,
            'label' => $status->label(),
        ])->all();
    }
}
