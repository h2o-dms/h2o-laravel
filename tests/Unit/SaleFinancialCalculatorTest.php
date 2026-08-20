<?php

namespace Tests\Unit;

use App\Sales\Financials\MarginVatRateResolver;
use App\Sales\Financials\MoneyBreakdown;
use App\Sales\Financials\SaleFinancialCalculator;
use App\Sales\Financials\SaleFinancialInput;
use App\Sales\Financials\VatScheme;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

class SaleFinancialCalculatorTest extends TestCase
{
    public function test_margin_sale_persists_every_component_and_adds_sale_charges_to_revenue(): void
    {
        $calculation = (new SaleFinancialCalculator)->calculate(new SaleFinancialInput(
            vatScheme: VatScheme::Margin,
            saleVatRate: '0.00',
            marginVatRate: '23.00',
            vehicleRetailGross: '20000.00',
            saleCharges: new MoneyBreakdown('100.00', '23.00', '123.00'),
            purchase: new MoneyBreakdown('15000.00', '0.00', '15000.00'),
            taxesAndCharges: new MoneyBreakdown('1000.00', '0.00', '1000.00'),
            warrantyCost: new MoneyBreakdown('500.00', '0.00', '500.00'),
            administrationCost: new MoneyBreakdown('200.00', '0.00', '200.00'),
            reconditioningCost: new MoneyBreakdown('300.00', '0.00', '300.00'),
            aftersalesCost: new MoneyBreakdown('100.00', '0.00', '100.00'),
            partsCost: new MoneyBreakdown('400.00', '0.00', '400.00'),
            otherCost: MoneyBreakdown::zero(),
            financeSubsidy: '250.00',
        ))->toDatabase();

        self::assertSame('4000.00', $calculation['taxable_margin']);
        self::assertSame('747.97', $calculation['margin_vat']);
        self::assertSame('19352.03', $calculation['invoice_net']);
        self::assertSame('770.97', $calculation['invoice_vat']);
        self::assertSame('20123.00', $calculation['invoice_gross']);
        self::assertSame('3252.03', $calculation['accounting_net_profit']);
        self::assertSame('1852.03', $calculation['actual_net_profit']);
        self::assertSame('2102.03', $calculation['profit_including_finance_subsidy']);
        self::assertSame('17500.00', $calculation['total_cost_net']);
    }

    public function test_negative_margin_keeps_the_full_loss_and_applies_no_margin_vat(): void
    {
        $calculation = (new SaleFinancialCalculator)->calculate($this->input(
            VatScheme::Margin,
            retailGross: '10000.00',
            purchase: new MoneyBreakdown('12000.00', '0.00', '12000.00'),
        ))->toDatabase();

        self::assertSame('-2000.00', $calculation['taxable_margin']);
        self::assertSame('0.00', $calculation['margin_vat']);
        self::assertSame('-2000.00', $calculation['accounting_net_profit']);
        self::assertSame('-2000.00', $calculation['actual_net_profit']);
    }

    public function test_qualifying_sale_uses_recorded_sale_rate_and_deducts_warranty_once(): void
    {
        $calculation = (new SaleFinancialCalculator)->calculate($this->input(
            VatScheme::Qualifying,
            retailGross: '12300.00',
            saleVatRate: '23.00',
            purchase: new MoneyBreakdown('5000.00', '1150.00', '6150.00'),
            taxes: new MoneyBreakdown('1000.00', '0.00', '1000.00'),
            warranty: new MoneyBreakdown('500.00', '0.00', '500.00'),
        ))->toDatabase();

        self::assertSame('2113.01', $calculation['vehicle_output_vat']);
        self::assertSame('10186.99', $calculation['invoice_net']);
        self::assertSame('4186.99', $calculation['accounting_net_profit']);
        self::assertSame('3686.99', $calculation['actual_net_profit']);
        self::assertSame('6500.00', $calculation['total_cost_net']);
        self::assertSame('7650.00', $calculation['total_cost_gross']);
    }

    public function test_margin_vat_rate_is_resolved_from_the_sale_tax_date(): void
    {
        $resolver = new MarginVatRateResolver([
            ['from' => '2020-01-01', 'to' => '2020-08-31', 'rate' => '23.00'],
            ['from' => '2020-09-01', 'to' => '2021-02-28', 'rate' => '21.00'],
            ['from' => '2021-03-01', 'to' => null, 'rate' => '23.00'],
        ]);

        self::assertSame('23.00', $resolver->resolve(new DateTimeImmutable('2020-08-31')));
        self::assertSame('21.00', $resolver->resolve(new DateTimeImmutable('2020-09-01')));
        self::assertSame('21.00', $resolver->resolve(new DateTimeImmutable('2021-02-28')));
        self::assertSame('23.00', $resolver->resolve(new DateTimeImmutable('2021-03-01')));
    }

    public function test_money_breakdowns_must_reconcile(): void
    {
        $this->expectException(DomainException::class);

        new MoneyBreakdown('100.00', '23.00', '122.99');
    }

    private function input(
        VatScheme $scheme,
        string $retailGross,
        string $saleVatRate = '0.00',
        ?MoneyBreakdown $purchase = null,
        ?MoneyBreakdown $taxes = null,
        ?MoneyBreakdown $warranty = null,
    ): SaleFinancialInput {
        return new SaleFinancialInput(
            vatScheme: $scheme,
            saleVatRate: $saleVatRate,
            marginVatRate: '23.00',
            vehicleRetailGross: $retailGross,
            saleCharges: MoneyBreakdown::zero(),
            purchase: $purchase ?? MoneyBreakdown::zero(),
            taxesAndCharges: $taxes ?? MoneyBreakdown::zero(),
            warrantyCost: $warranty ?? MoneyBreakdown::zero(),
            administrationCost: MoneyBreakdown::zero(),
            reconditioningCost: MoneyBreakdown::zero(),
            aftersalesCost: MoneyBreakdown::zero(),
            partsCost: MoneyBreakdown::zero(),
            otherCost: MoneyBreakdown::zero(),
        );
    }
}
