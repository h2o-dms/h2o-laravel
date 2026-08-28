<?php

namespace App\Sales;

enum VehicleSaleStatus: string
{
    case AwaitingInvoice = 'awaiting invoice';
    case AwaitingApproval = 'awaiting approval';
    case Sold = 'sold';
    case Cancelled = 'cancelled';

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

    /** @return array<int, array{value:string,label:string}> */
    public static function editableOptions(): array
    {
        return collect(self::cases())
            ->reject(fn (self $status): bool => $status === self::Cancelled)
            ->map(fn (self $status): array => ['value' => $status->value, 'label' => $status->label()])
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<int, string> */
    public static function editableValues(): array
    {
        return array_column(self::editableOptions(), 'value');
    }
}
