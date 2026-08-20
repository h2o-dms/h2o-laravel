<?php

namespace App\Sales\Financials;

use DomainException;

final class MoneyBreakdown
{
    public readonly string $net;

    public readonly string $vat;

    public readonly string $gross;

    public function __construct(string $net, string $vat, string $gross)
    {
        $netCents = DecimalMoney::cents($net);
        $vatCents = DecimalMoney::cents($vat);
        $grossCents = DecimalMoney::cents($gross);

        if ($netCents + $vatCents !== $grossCents) {
            throw new DomainException('Net amount plus VAT must equal the gross amount.');
        }

        $this->net = DecimalMoney::decimal($netCents);
        $this->vat = DecimalMoney::decimal($vatCents);
        $this->gross = DecimalMoney::decimal($grossCents);
    }

    public static function zero(): self
    {
        return new self('0.00', '0.00', '0.00');
    }

    /** @return array{net:string, vat:string, gross:string} */
    public function toArray(): array
    {
        return [
            'net' => $this->net,
            'vat' => $this->vat,
            'gross' => $this->gross,
        ];
    }

    public function netCents(): int
    {
        return DecimalMoney::cents($this->net);
    }

    public function vatCents(): int
    {
        return DecimalMoney::cents($this->vat);
    }

    public function grossCents(): int
    {
        return DecimalMoney::cents($this->gross);
    }
}
