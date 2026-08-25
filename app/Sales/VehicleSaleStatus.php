<?php

namespace App\Sales;

enum VehicleSaleStatus: string
{
    case AwaitingInvoice = 'awaiting invoice';
    case AwaitingApproval = 'awaiting approval';
    case Sold = 'sold';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
