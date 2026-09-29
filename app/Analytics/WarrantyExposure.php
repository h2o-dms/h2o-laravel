<?php

namespace App\Analytics;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class WarrantyExposure
{
    /** @return array{live_count:int,expired_count:int,lifetime_average:float,total:float,within_three_months:float,three_to_six_months:float,after_six_months:float} */
    public function forDealer(int $dealerId): array
    {
        $today = now(config('h2o.display_timezone'))->startOfDay();
        $todayDate = $today->toDateString();
        $threeMonths = $today->copy()->addMonthsNoOverflow(3)->toDateString();
        $sixMonths = $today->copy()->addMonthsNoOverflow(6)->toDateString();
        $sales = DB::table('sales as s')
            ->join('sales_extras as se', 'se.id', '=', 's.id')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->where('s.dealer_id', $dealerId)
            ->where('v.dealer_id', $dealerId)
            ->where('s.status', 'sold')
            ->whereDate('s.date', '<=', $todayDate)
            ->whereNotNull('se.warranty_expiry')
            ->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('applied_costs as ac')
                ->whereColumn('ac.vehicle_id', 's.vehicle_id')
                ->where('ac.dealer_id', $dealerId)
                ->where('ac.status', 'active')
                ->where('ac.is_internal_warranty_snapshot', true))
            ->get(['s.id', 's.date as sale_date', 'se.warranty_expiry as expiry_date', 'v.registration']);
        $live = $sales->filter(fn (object $sale): bool => substr($sale->expiry_date, 0, 10) >= $todayDate);
        $expired = $sales->reject(fn (object $sale): bool => substr($sale->expiry_date, 0, 10) >= $todayDate);
        $withinThree = $live->filter(fn (object $sale): bool => substr($sale->expiry_date, 0, 10) <= $threeMonths)->count();
        $threeToSix = $live->filter(fn (object $sale): bool => substr($sale->expiry_date, 0, 10) > $threeMonths
            && substr($sale->expiry_date, 0, 10) <= $sixMonths)->count();
        $afterSix = $live->count() - $withinThree - $threeToSix;
        $average = $this->expiredAverage($dealerId, $expired);

        return [
            'live_count' => $live->count(),
            'expired_count' => $expired->count(),
            'lifetime_average' => round($average, 2),
            'total' => round($live->count() * $average, 2),
            'within_three_months' => round($withinThree * $average, 2),
            'three_to_six_months' => round($threeToSix * $average, 2),
            'after_six_months' => round($afterSix * $average, 2),
        ];
    }

    /** @param Collection<int, object> $expired */
    private function expiredAverage(int $dealerId, Collection $expired): float
    {
        if ($expired->isEmpty()) {
            return 0;
        }

        $byRegistration = $expired->filter(fn (object $sale): bool => $this->registration($sale->registration) !== '')
            ->groupBy(fn (object $sale): string => $this->registration($sale->registration));
        if ($byRegistration->isEmpty()) {
            return 0;
        }

        $jobs = DB::table('job_cards as j')
            ->join('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->where('j.dealer_id', $dealerId)
            ->where('j.status', 'closed')
            ->where('wc.name', 'Internal Warranty')
            ->whereIn('l.item_type', ['cost', 'part'])
            ->whereDate('j.date', '>=', $expired->min(fn (object $sale): string => substr($sale->sale_date, 0, 10)))
            ->whereDate('j.date', '<=', $expired->max(fn (object $sale): string => substr($sale->expiry_date, 0, 10)))
            ->select(['j.id', 'j.registration', 'j.date'])
            ->selectRaw('SUM(COALESCE(l.net_amount_snapshot, l.total, 0)) as cost')
            ->groupBy('j.id', 'j.registration', 'j.date')
            ->get();
        $cost = $jobs->sum(function (object $job) use ($byRegistration): float {
            $coveredSales = $byRegistration->get($this->registration($job->registration), collect());
            $jobDate = substr($job->date, 0, 10);

            return $coveredSales->contains(fn (object $sale): bool => substr($sale->sale_date, 0, 10) <= $jobDate
                && $jobDate <= substr($sale->expiry_date, 0, 10)) ? (float) $job->cost : 0;
        });

        return (float) $cost / $expired->count();
    }

    private function registration(?string $registration): string
    {
        return strtoupper(str_replace(' ', '', trim($registration ?? '')));
    }
}
