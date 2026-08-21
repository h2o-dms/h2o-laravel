<?php

namespace App\Quotes;

enum QuoteLineType: string
{
    case Stock = 'stock';
    case Part = 'part';
    case Cost = 'cost';
    case FreeType = 'freetype';

    public function label(): string
    {
        return match ($this) {
            self::Stock => 'Current Stock',
            self::Part => 'Part',
            self::Cost => 'Cost / Add-on',
            self::FreeType => 'Free Type',
        };
    }

    public function requiresItem(): bool
    {
        return $this !== self::FreeType;
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
