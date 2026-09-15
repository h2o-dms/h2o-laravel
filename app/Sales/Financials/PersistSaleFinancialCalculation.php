<?php

namespace App\Sales\Financials;

use App\Models\Sale;
use App\Models\SaleFinancial;
use DomainException;
use Illuminate\Support\Facades\DB;

final class PersistSaleFinancialCalculation
{
    private const LOCKED_INVOICE_COLUMNS = [
        'vat_type_id', 'currency', 'jurisdiction', 'vat_scheme', 'sale_vat_rate',
        'margin_vat_rate', 'vehicle_retail_gross', 'sale_charges_net',
        'sale_charges_vat', 'sale_charges_gross', 'invoice_net', 'invoice_vat',
        'invoice_gross', 'taxable_vehicle_gross', 'taxable_margin',
        'vehicle_output_vat', 'margin_vat',
    ];

    public function __construct(
        private readonly SaleFinancialCalculator $calculator,
    ) {}

    public function handle(Sale $sale, SaleFinancialInput $input): SaleFinancial
    {
        if (! $sale->exists || $sale->dealer_id === null) {
            throw new DomainException('A persisted dealer sale is required for financial calculation.');
        }

        $values = $this->calculator->calculate($input)->toDatabase();

        return DB::transaction(function () use ($sale, $values): SaleFinancial {
            $existing = SaleFinancial::query()
                ->whereKey($sale->getKey())
                ->lockForUpdate()
                ->first();

            if ($existing?->invoice_locked_at !== null && $sale->financial_document_id !== null) {
                $values = array_replace($values, $existing->only(self::LOCKED_INVOICE_COLUMNS));
            }

            $financial = SaleFinancial::query()->updateOrCreate(
                ['sale_id' => $sale->getKey()],
                [
                    ...$values,
                    'dealer_id' => $sale->dealer_id,
                    'calculated_at' => now('UTC'),
                ],
            );

            $sale->update([
                'vat' => $financial->invoice_vat,
                'costs' => $this->sum($financial, [
                    'warranty_cost_net',
                    'administration_cost_net',
                    'reconditioning_cost_net',
                    'aftersales_cost_net',
                    'other_cost_net',
                ]),
                'costs_vat' => $this->sum($financial, [
                    'warranty_cost_vat',
                    'administration_cost_vat',
                    'reconditioning_cost_vat',
                    'aftersales_cost_vat',
                    'other_cost_vat',
                ]),
                'parts' => $financial->parts_cost_net,
                'parts_vat' => $financial->parts_cost_vat,
                'net_invoice' => $financial->invoice_net,
                'gross_profit' => $financial->accounting_gross_profit,
                'gross_net_profit' => $financial->accounting_net_profit,
                'net_profit' => $financial->actual_net_profit,
                'finance_subsidy' => $financial->finance_subsidy,
            ]);

            return $financial;
        });
    }

    /** @param array<int, string> $columns */
    private function sum(SaleFinancial $financial, array $columns): string
    {
        return number_format(array_sum(array_map(
            static fn (string $column): float => (float) $financial->{$column},
            $columns,
        )), 2, '.', '');
    }
}
