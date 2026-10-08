<?php

namespace App\Vehicles;

use App\Models\JobCard;
use App\Sales\Financials\DecimalMoney;
use App\Sales\Financials\MoneyBreakdown;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class VehicleWorkshopCosts
{
    /** @param array<int, int> $vehicleIds @return Collection<int, MoneyBreakdown> */
    public function totals(int $dealerId, array $vehicleIds, ?string $asOf = null): Collection
    {
        if ($vehicleIds === []) {
            return collect();
        }
        $jobs = JobCard::query()->forDealer($dealerId)->whereIn('vehicle_id', $vehicleIds)->where('status', 'closed')
            ->where(fn ($query) => $query->whereNull('warranty_partner_id')->orWhere('warranty_partner_id', 0))
            ->when($asOf, fn ($query, $date) => $query->whereDate(DB::raw('COALESCE(closure_document_date, date)'), '<=', $date))
            ->get();
        $jobs->filter(fn ($job) => $job->closure_parts_cost_net === null)
            ->load(['jobCardLines' => fn ($query) => $query->where('item_type', 'part')]);
        $jobs->filter(fn ($job) => $job->closure_parts_cost_net !== null)->load('workCategory');
        $totals = [];
        foreach ($jobs as $job) {
            $net = $vat = 0;
            if ($job->closure_parts_cost_net !== null) {
                // New closures retain acquisition costs; never add their retail lines again.
                $category = $job->workCategory;
                if (! $category || ($category->dealer_id && (int) $category->dealer_id !== $dealerId)
                    || ! in_array($category->billingCategory(), ['Internal Work', 'Internal Warranty'], true)) {
                    continue;
                }
                $net = DecimalMoney::cents((string) $job->closure_parts_cost_net);
            } else {
                // Imported closures have no acquisition snapshot. Match the legacy line totals and per-line VAT rounding.
                foreach ($job->jobCardLines as $line) {
                    $amount = DecimalMoney::cents($this->decimal($line->total));
                    $net += $amount;
                    $vat += DecimalMoney::percentage($amount, DecimalMoney::rateBasisPoints($this->decimal($line->vat)));
                }
            }
            $totals[$job->vehicle_id]['net'] = ($totals[$job->vehicle_id]['net'] ?? 0) + $net;
            $totals[$job->vehicle_id]['vat'] = ($totals[$job->vehicle_id]['vat'] ?? 0) + $vat;
        }

        return collect($totals)->map(fn ($amounts) => new MoneyBreakdown(
            DecimalMoney::decimal($amounts['net']), DecimalMoney::decimal($amounts['vat']),
            DecimalMoney::decimal($amounts['net'] + $amounts['vat']),
        ));
    }

    private function decimal(mixed $value): string
    {
        return number_format(is_numeric($value) ? (float) $value : 0.0, 2, '.', '');
    }
}
