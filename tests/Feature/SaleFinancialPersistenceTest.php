<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Sales\Financials\MoneyBreakdown;
use App\Sales\Financials\PersistSaleFinancialCalculation;
use App\Sales\Financials\SaleFinancialCalculator;
use App\Sales\Financials\SaleFinancialInput;
use App\Sales\Financials\VatScheme;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SaleFinancialPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('dealers', function (Blueprint $table): void {
            $table->increments('id');
        });
        Schema::create('vat_types', function (Blueprint $table): void {
            $table->increments('id');
        });
        Schema::create('sales', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('dealer_id')->nullable();
            foreach ([
                'vat', 'costs', 'costs_vat', 'parts', 'parts_vat', 'net_invoice',
                'gross_profit', 'gross_net_profit', 'net_profit', 'finance_subsidy',
            ] as $column) {
                $table->decimal($column, 14, 2)->default(0);
            }
        });

        $migration = require database_path('migrations/2026_08_20_000000_create_sale_financial_tables.php');
        $migration->up();
    }

    public function test_calculation_is_stored_as_the_current_sale_financial_projection(): void
    {
        DB::table('dealers')->insert(['id' => 10]);
        $saleId = DB::table('sales')->insertGetId(['dealer_id' => 10]);
        $sale = Sale::query()->findOrFail($saleId);
        $persist = new PersistSaleFinancialCalculation(new SaleFinancialCalculator);

        $input = new SaleFinancialInput(
            vatScheme: VatScheme::Margin,
            saleVatRate: '0.00',
            marginVatRate: '23.00',
            vehicleRetailGross: '15000.00',
            saleCharges: MoneyBreakdown::zero(),
            purchase: new MoneyBreakdown('12000.00', '0.00', '12000.00'),
            taxesAndCharges: MoneyBreakdown::zero(),
            warrantyCost: MoneyBreakdown::zero(),
            administrationCost: MoneyBreakdown::zero(),
            reconditioningCost: MoneyBreakdown::zero(),
            aftersalesCost: MoneyBreakdown::zero(),
            partsCost: MoneyBreakdown::zero(),
            otherCost: MoneyBreakdown::zero(),
        );

        $persist->handle($sale, $input);
        $persist->handle($sale, $input);

        $this->assertDatabaseCount('sale_financials', 1);
        $this->assertDatabaseHas('sale_financials', [
            'sale_id' => $saleId,
            'dealer_id' => 10,
            'margin_vat' => 560.98,
            'actual_net_profit' => 2439.02,
            'calculation_version' => SaleFinancialCalculator::VERSION,
        ]);
        $this->assertSame('2439.02', $sale->financial()->sole()->actual_net_profit);
        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'vat' => 560.98,
            'net_profit' => 2439.02,
            'gross_profit' => 3000.00,
            'gross_net_profit' => 2439.02,
        ]);
    }
}
