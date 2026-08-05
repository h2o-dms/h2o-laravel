<?php

namespace App\Leads;

enum LeadStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Converted = 'converted';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Closed => 'Closed',
            self::Converted => 'Converted',
        };
    }

    /** @return array<int, array{value:string, label:string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
