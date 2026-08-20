<?php

namespace App\Sales\Financials;

use DomainException;

final class DecimalMoney
{
    public static function cents(string $amount): int
    {
        $amount = trim($amount);

        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw new DomainException("Invalid monetary amount [{$amount}].");
        }

        $fraction = str_pad($matches[3] ?? '', 2, '0');
        $cents = ((int) $matches[2] * 100) + (int) $fraction;

        return ($matches[1] ?? '') === '-' ? -$cents : $cents;
    }

    public static function decimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    public static function rateBasisPoints(string $rate): int
    {
        $basisPoints = self::cents($rate);

        if ($basisPoints < 0 || $basisPoints > 10000) {
            throw new DomainException("Invalid VAT rate [{$rate}].");
        }

        return $basisPoints;
    }

    public static function includedVat(int $grossCents, int $rateBasisPoints): int
    {
        if ($grossCents === 0 || $rateBasisPoints === 0) {
            return 0;
        }

        $netCents = self::divideRounded(
            $grossCents * 10000,
            10000 + $rateBasisPoints,
        );

        return $grossCents - $netCents;
    }

    public static function percentage(int $amountCents, int $rateBasisPoints): int
    {
        return self::divideRounded($amountCents * $rateBasisPoints, 10000);
    }

    private static function divideRounded(int $numerator, int $denominator): int
    {
        $sign = $numerator < 0 ? -1 : 1;
        $absolute = abs($numerator);

        return $sign * intdiv($absolute + intdiv($denominator, 2), $denominator);
    }
}
