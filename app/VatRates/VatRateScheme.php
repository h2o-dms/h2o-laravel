<?php

namespace App\VatRates;

enum VatRateScheme: string
{
    case Margin = 'margin';
    case Qualifying = 'qualifying';

    public function label(): string
    {
        return match ($this) {
            self::Margin => 'Margin',
            self::Qualifying => 'VAT Qualifying',
        };
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $scheme): array => ['value' => $scheme->value, 'label' => $scheme->label()],
            self::cases(),
        );
    }
}
