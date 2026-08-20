<?php

namespace App\Sales\Financials;

use App\Models\Sale;
use App\Models\SaleFinancial;
use DomainException;
use Illuminate\Support\Facades\DB;

final class PersistSaleFinancialCalculation
{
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
            return SaleFinancial::query()->updateOrCreate(
                ['sale_id' => $sale->getKey()],
                [
                    ...$values,
                    'dealer_id' => $sale->dealer_id,
                    'calculated_at' => now('UTC'),
                ],
            );
        });
    }
}
