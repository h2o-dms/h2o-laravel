<?php

namespace App\VatRates;

enum VatRateType: string
{
    case Purchases = 'purchases';
    case Sales = 'sales';
    case Overheads = 'overheads';

    public function label(): string
    {
        return match ($this) {
            self::Purchases => 'Purchases',
            self::Sales => 'Sales',
            self::Overheads => 'Overheads',
        };
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
