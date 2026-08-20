<?php

namespace App\Parts;

use DomainException;

final class DecimalQuantity
{
    public static function thousandths(string $quantity): int
    {
        $quantity = trim($quantity);

        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d{1,3}))?$/', $quantity, $matches)) {
            throw new DomainException("Invalid inventory quantity [{$quantity}].");
        }

        $fraction = str_pad($matches[3] ?? '', 3, '0');
        $thousandths = ((int) $matches[2] * 1000) + (int) $fraction;

        return ($matches[1] ?? '') === '-' ? -$thousandths : $thousandths;
    }

    public static function decimal(int $thousandths): string
    {
        $sign = $thousandths < 0 ? '-' : '';
        $absolute = abs($thousandths);

        return sprintf('%s%d.%03d', $sign, intdiv($absolute, 1000), $absolute % 1000);
    }
}
