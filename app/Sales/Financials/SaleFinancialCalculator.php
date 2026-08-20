<?php

namespace App\Sales\Financials;

final class SaleFinancialCalculator
{
    public const VERSION = 1;

    public function calculate(SaleFinancialInput $input): SaleFinancialCalculation
    {
        $retailGross = DecimalMoney::cents($input->vehicleRetailGross);
        $financeSubsidy = DecimalMoney::cents($input->financeSubsidy);
        $taxableVehicleGross = $retailGross - $input->taxesAndCharges->grossCents();
        $accountingGrossProfit = $taxableVehicleGross - $input->purchase->grossCents();

        $marginVat = 0;
        if ($input->vatScheme === VatScheme::Margin && $accountingGrossProfit > 0) {
            $marginVat = DecimalMoney::includedVat(
                $accountingGrossProfit,
                DecimalMoney::rateBasisPoints($input->marginVatRate),
            );
        }

        $vehicleOutputVat = $input->vatScheme === VatScheme::Margin
            ? $marginVat
            : DecimalMoney::includedVat(
                $taxableVehicleGross,
                DecimalMoney::rateBasisPoints($input->saleVatRate),
            );

        $vehicleInvoiceNet = $retailGross - $vehicleOutputVat;
        $invoiceNet = $vehicleInvoiceNet + $input->saleCharges->netCents();
        $invoiceVat = $vehicleOutputVat + $input->saleCharges->vatCents();
        $invoiceGross = $retailGross + $input->saleCharges->grossCents();

        $accountingNetProfit = $vehicleInvoiceNet
            - $input->purchase->netCents()
            - $input->taxesAndCharges->netCents();

        $profitCostsNet = $input->warrantyCost->netCents()
            + $input->administrationCost->netCents()
            + $input->reconditioningCost->netCents()
            + $input->aftersalesCost->netCents()
            + $input->partsCost->netCents()
            + $input->otherCost->netCents();

        $actualNetProfit = $accountingNetProfit
            + $input->saleCharges->netCents()
            - $profitCostsNet;

        $costs = [
            $input->purchase,
            $input->taxesAndCharges,
            $input->warrantyCost,
            $input->administrationCost,
            $input->reconditioningCost,
            $input->aftersalesCost,
            $input->partsCost,
            $input->otherCost,
        ];

        $totalCostNet = array_sum(array_map(
            static fn (MoneyBreakdown $cost): int => $cost->netCents(),
            $costs,
        ));
        $totalCostVat = array_sum(array_map(
            static fn (MoneyBreakdown $cost): int => $cost->vatCents(),
            $costs,
        ));
        $totalCostGross = array_sum(array_map(
            static fn (MoneyBreakdown $cost): int => $cost->grossCents(),
            $costs,
        ));

        return new SaleFinancialCalculation($input, [
            'vehicle_retail_gross' => $retailGross,
            ...$this->breakdown('sale_charges', $input->saleCharges),
            'invoice_net' => $invoiceNet,
            'invoice_vat' => $invoiceVat,
            'invoice_gross' => $invoiceGross,
            ...$this->breakdown('purchase', $input->purchase),
            ...$this->breakdown('taxes_and_charges', $input->taxesAndCharges),
            ...$this->breakdown('warranty_cost', $input->warrantyCost),
            ...$this->breakdown('administration_cost', $input->administrationCost),
            ...$this->breakdown('reconditioning_cost', $input->reconditioningCost),
            ...$this->breakdown('aftersales_cost', $input->aftersalesCost),
            ...$this->breakdown('parts_cost', $input->partsCost),
            ...$this->breakdown('other_cost', $input->otherCost),
            'total_cost_net' => $totalCostNet,
            'total_cost_vat' => $totalCostVat,
            'total_cost_gross' => $totalCostGross,
            'taxable_vehicle_gross' => $taxableVehicleGross,
            'taxable_margin' => $input->vatScheme === VatScheme::Margin ? $accountingGrossProfit : 0,
            'vehicle_output_vat' => $vehicleOutputVat,
            'margin_vat' => $marginVat,
            'accounting_gross_profit' => $accountingGrossProfit,
            'accounting_net_profit' => $accountingNetProfit,
            'actual_net_profit' => $actualNetProfit,
            'finance_subsidy' => $financeSubsidy,
            'profit_including_finance_subsidy' => $actualNetProfit + $financeSubsidy,
        ], self::VERSION);
    }

    /** @return array<string, int> */
    private function breakdown(string $prefix, MoneyBreakdown $amount): array
    {
        return [
            $prefix.'_net' => $amount->netCents(),
            $prefix.'_vat' => $amount->vatCents(),
            $prefix.'_gross' => $amount->grossCents(),
        ];
    }
}
