<?php

namespace App\VatRates;

enum VatRateType: string
{
    case Purchases = 'purchases';
    case Sales = 'sales';
    case Overheads = 'overheads';
    case Transactions = 'transactions';

    public function label(): string
    {
        return match ($this) {
            self::Purchases => 'Purchases',
            self::Sales => 'Sales',
            self::Overheads => 'Overheads',
            self::Transactions => 'Transactions',
        };
    }

    public function compatibleTypes(): array
    {
        return match ($this) {
            self::Overheads, self::Transactions => ['overheads', 'transactions'],
            default => [$this->value],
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
