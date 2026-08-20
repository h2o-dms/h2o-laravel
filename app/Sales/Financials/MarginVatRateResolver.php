<?php

namespace App\Sales\Financials;

use DateTimeInterface;
use DomainException;

final class MarginVatRateResolver
{
    /** @param array<int, array{from:string, to:?string, rate:string}>|null $periods */
    public function __construct(private readonly ?array $periods = null) {}

    public function resolve(DateTimeInterface $date): string
    {
        $dateValue = $date->format('Y-m-d');
        $periods = $this->periods ?? config('financials.margin_vat_rates', []);

        foreach ($periods as $period) {
            if ($dateValue < $period['from']) {
                continue;
            }

            if ($period['to'] !== null && $dateValue > $period['to']) {
                continue;
            }

            return DecimalMoney::decimal(DecimalMoney::cents($period['rate']));
        }

        throw new DomainException("No Margin VAT rate is configured for [{$dateValue}].");
    }
}
