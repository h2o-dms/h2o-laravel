<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('vehicles')
            ->whereRaw('LOWER(TRIM(status)) = ?', ['booked'])
            ->update(['status' => 'awaiting invoice']);

        DB::table('vehicles')
            ->whereRaw('LOWER(TRIM(type)) = ?', ['used'])
            ->update(['type' => 'used vehicle']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `vehicles` MODIFY `dealer_id` int(11) NOT NULL');
        }

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->index(['dealer_id', 'status', 'date_bought'], 'vehicles_inventory_status_date_index');
            $table->index(['dealer_id', 'registration', 'status'], 'vehicles_inventory_registration_index');
            $table->index(['dealer_id', 'chassis', 'status'], 'vehicles_inventory_chassis_index');
            $table->index(['dealer_id', 'stock_number'], 'vehicles_dealer_stock_number_index');
        });

        Schema::table('vehicle_extras', function (Blueprint $table): void {
            $table->index(['key_location', 'key_position'], 'vehicle_extras_key_position_index');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_extras', function (Blueprint $table): void {
            $table->dropIndex('vehicle_extras_key_position_index');
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropIndex('vehicles_inventory_status_date_index');
            $table->dropIndex('vehicles_inventory_registration_index');
            $table->dropIndex('vehicles_inventory_chassis_index');
            $table->dropIndex('vehicles_dealer_stock_number_index');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `vehicles` MODIFY `dealer_id` int(11) NULL DEFAULT NULL');
        }
    }
};
