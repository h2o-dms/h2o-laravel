<?php

namespace App\Vehicles;

use App\Models\Dealer;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class VehiclePriceChecker
{
    public function days(Vehicle $vehicle, int $intervalDays, ?CarbonInterface $today = null): ?int
    {
        $status = strtolower(trim((string) $vehicle->extra?->price_check));

        if ($status === '' || $status === 'x') {
            return null;
        }

        $today = $this->localDate($today);
        $lastCheck = $vehicle->extra?->last_check?->toImmutable()->startOfDay();

        if ($lastCheck) {
            if ($status === 'green') {
                $dueDate = $lastCheck->addDays(max(0, $intervalDays));
                $days = (int) $today->diffInDays($dueDate);

                return $today->greaterThan($dueDate) ? -$days : $days;
            }

            return (int) $lastCheck->diffInDays($today);
        }

        return $vehicle->date_bought
            ? (int) $vehicle->date_bought->toImmutable()->startOfDay()->diffInDays($today)
            : null;
    }

    public function markChecked(Vehicle $vehicle, ?CarbonInterface $checkedAt = null): VehicleExtra
    {
        return VehicleExtra::query()->updateOrCreate(
            ['id' => $vehicle->getKey()],
            [
                'price_check' => 'green',
                'last_check' => $this->localDate($checkedAt)->toDateString(),
            ],
        );
    }

    public function expireDueChecks(?CarbonInterface $runAt = null): int
    {
        $today = $this->localDate($runAt);
        $updated = 0;

        Dealer::query()
            ->where('status', 'active')
            ->select(['id', 'price_check'])
            ->orderBy('id')
            ->chunkById(100, function ($dealers) use ($today, &$updated): void {
                foreach ($dealers as $dealer) {
                    $cutoff = $today->subDays(max(0, (int) $dealer->price_check))->toDateString();

                    $updated += DB::table('vehicle_extras')
                        ->where('price_check', 'green')
                        ->where(function ($query) use ($cutoff): void {
                            $query->whereNull('last_check')->orWhereDate('last_check', '<=', $cutoff);
                        })
                        ->whereExists(function ($query) use ($dealer): void {
                            $query->selectRaw('1')
                                ->from('vehicles')
                                ->whereColumn('vehicles.id', 'vehicle_extras.id')
                                ->where('vehicles.dealer_id', $dealer->getKey())
                                ->where('vehicles.status', VehicleStatus::Stock->value);
                        })
                        ->update([
                            'price_check' => 'red',
                            'last_check' => $today->toDateString(),
                        ]);
                }
            });

        return $updated;
    }

    private function localDate(?CarbonInterface $date): CarbonImmutable
    {
        return ($date
            ? CarbonImmutable::instance($date)
            : CarbonImmutable::now(config('h2o.display_timezone')))
            ->setTimezone(config('h2o.display_timezone'))
            ->startOfDay();
    }
}
