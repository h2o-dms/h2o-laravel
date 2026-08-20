<?php

namespace App\Sales\Financials;

use DomainException;

final class SaleFinancialInput
{
    public readonly string $saleVatRate;

    public readonly string $marginVatRate;

    public readonly string $vehicleRetailGross;

    public readonly string $financeSubsidy;

    public readonly string $currency;

    public readonly string $jurisdiction;

    public function __construct(
        public readonly VatScheme $vatScheme,
        string $saleVatRate,
        string $marginVatRate,
        string $vehicleRetailGross,
        public readonly MoneyBreakdown $saleCharges,
        public readonly MoneyBreakdown $purchase,
        public readonly MoneyBreakdown $taxesAndCharges,
        public readonly MoneyBreakdown $warrantyCost,
        public readonly MoneyBreakdown $administrationCost,
        public readonly MoneyBreakdown $reconditioningCost,
        public readonly MoneyBreakdown $aftersalesCost,
        public readonly MoneyBreakdown $partsCost,
        public readonly MoneyBreakdown $otherCost,
        string $financeSubsidy = '0.00',
        public readonly ?int $vatTypeId = null,
        string $currency = 'EUR',
        string $jurisdiction = 'IE',
    ) {
        DecimalMoney::rateBasisPoints($saleVatRate);
        DecimalMoney::rateBasisPoints($marginVatRate);

        $this->saleVatRate = DecimalMoney::decimal(DecimalMoney::cents($saleVatRate));
        $this->marginVatRate = DecimalMoney::decimal(DecimalMoney::cents($marginVatRate));
        $this->vehicleRetailGross = DecimalMoney::decimal(DecimalMoney::cents($vehicleRetailGross));
        $this->financeSubsidy = DecimalMoney::decimal(DecimalMoney::cents($financeSubsidy));
        $this->currency = strtoupper(trim($currency));
        $this->jurisdiction = strtoupper(trim($jurisdiction));

        if (! preg_match('/^[A-Z]{3}$/', $this->currency)) {
            throw new DomainException("Invalid currency [{$currency}].");
        }

        if (! preg_match('/^[A-Z]{2}$/', $this->jurisdiction)) {
            throw new DomainException("Invalid jurisdiction [{$jurisdiction}].");
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'vat_scheme' => $this->vatScheme->value,
            'sale_vat_rate' => $this->saleVatRate,
            'margin_vat_rate' => $this->marginVatRate,
            'vehicle_retail_gross' => $this->vehicleRetailGross,
            'sale_charges' => $this->saleCharges->toArray(),
            'purchase' => $this->purchase->toArray(),
            'taxes_and_charges' => $this->taxesAndCharges->toArray(),
            'warranty_cost' => $this->warrantyCost->toArray(),
            'administration_cost' => $this->administrationCost->toArray(),
            'reconditioning_cost' => $this->reconditioningCost->toArray(),
            'aftersales_cost' => $this->aftersalesCost->toArray(),
            'parts_cost' => $this->partsCost->toArray(),
            'other_cost' => $this->otherCost->toArray(),
            'finance_subsidy' => $this->financeSubsidy,
            'vat_type_id' => $this->vatTypeId,
            'currency' => $this->currency,
            'jurisdiction' => $this->jurisdiction,
        ];
    }
}
