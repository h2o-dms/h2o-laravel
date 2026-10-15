<?php

namespace App\Sales;

use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Collection;

final class VehicleSalePrice
{
    /** @param array<int, array<string, mixed>> $charges */
    public static function invoiceGross(string $retailPrice, string $discount, array $charges): string
    {
        return DecimalMoney::decimal(
            DecimalMoney::cents($retailPrice)
            - DecimalMoney::cents($discount)
            + self::inputChargesGrossCents($charges),
        );
    }

    public static function retailPrice(string $salesInvoice, string $discount, Collection $charges, array $accessories = []): string
    {
        return DecimalMoney::decimal(
            DecimalMoney::cents($salesInvoice)
            + DecimalMoney::cents($discount)
            - self::storedChargesGrossCents($charges) - self::inputChargesGrossCents(VehicleSaleAccessories::charges($accessories)),
        );
    }

    /** @param array<int, array<string, mixed>> $charges */
    public static function inputChargesGrossCents(array $charges): int
    {
        return array_sum(array_map(function (array $charge): int {
            $net = DecimalMoney::cents(self::money($charge['net_amount'] ?? 0));
            $vat = DecimalMoney::percentage(
                $net,
                DecimalMoney::rateBasisPoints(self::rate($charge['vat_rate'] ?? 0)),
            );

            return $net + $vat;
        }, $charges));
    }

    public static function storedChargesGrossCents(Collection $charges): int
    {
        return $charges->sum(fn ($charge): int => DecimalMoney::cents(
            self::money($charge->gross_amount ?? 0),
        ));
    }

    private static function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private static function rate(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
