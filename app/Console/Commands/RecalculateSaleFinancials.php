<?php

namespace App\Console\Commands;

use App\Models\Sale;
use App\Sales\Financials\RecalculateVehicleSaleFinancials;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

final class RecalculateSaleFinancials extends Command
{
    protected $signature = 'sales:recalculate-financials
        {--dealer= : Limit recalculation to one dealer ID}
        {--sale= : Recalculate one sale ID}
        {--only-missing : Skip sales that already have a persisted calculation}
        {--chunk=200 : Number of sales loaded per batch}';

    protected $description = 'Rebuild and persist current vehicle sale profitability from normalized H2O data.';

    public function handle(RecalculateVehicleSaleFinancials $recalculate): int
    {
        $processed = 0;
        $skipped = 0;
        $failed = 0;
        $skipReasons = [];
        $query = Sale::query()
            ->whereNotIn('status', ['deleted', 'credited'])
            ->when($this->option('dealer'), fn (Builder $builder): Builder => $builder
                ->where('dealer_id', (int) $this->option('dealer')))
            ->when($this->option('sale'), fn (Builder $builder): Builder => $builder
                ->whereKey((int) $this->option('sale')))
            ->when($this->option('only-missing'), fn (Builder $builder): Builder => $builder
                ->whereDoesntHave('financial'))
            ->with([
                'charges', 'extra.vatType', 'financial',
                'vehicle.appliedCosts', 'vehicle.jobCards.workCategory',
            ])
            ->orderBy('id');

        $query->chunkById(max(1, (int) $this->option('chunk')), function ($sales) use (
            $recalculate,
            &$processed,
            &$skipped,
            &$failed,
            &$skipReasons,
        ): void {
            foreach ($sales as $sale) {
                if (! $sale->vehicle) {
                    $skipped++;
                    $skipReasons['Missing vehicle'] = ($skipReasons['Missing vehicle'] ?? 0) + 1;

                    continue;
                }

                if (! $sale->extra?->vatType) {
                    $skipped++;
                    $skipReasons['Missing VAT type'] = ($skipReasons['Missing VAT type'] ?? 0) + 1;

                    continue;
                }

                try {
                    $financial = $recalculate->handleSale($sale);
                    $financial ? $processed++ : $skipped++;
                } catch (Throwable $exception) {
                    $failed++;
                    $this->warn("Sale #{$sale->getKey()}: {$exception->getMessage()}");
                }
            }
        });

        $this->table(
            ['Recalculated', 'Skipped', 'Failed'],
            [[$processed, $skipped, $failed]],
        );

        if ($skipReasons !== []) {
            $this->table(
                ['Skip reason', 'Sales'],
                collect($skipReasons)->map(fn (int $count, string $reason): array => [$reason, $count])->values(),
            );
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
