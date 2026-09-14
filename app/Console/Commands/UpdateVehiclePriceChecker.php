<?php

namespace App\Console\Commands;

use App\Vehicles\VehiclePriceChecker;
use Illuminate\Console\Command;

final class UpdateVehiclePriceChecker extends Command
{
    protected $signature = 'vehicles:update-price-checker';

    protected $description = 'Mark overdue current-stock vehicle price checks as red';

    public function handle(VehiclePriceChecker $priceChecker): int
    {
        $updated = $priceChecker->expireDueChecks();

        $this->info("Updated {$updated} overdue vehicle price check(s).");

        return self::SUCCESS;
    }
}
