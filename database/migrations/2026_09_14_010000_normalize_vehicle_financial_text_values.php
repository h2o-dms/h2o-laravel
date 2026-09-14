<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vehicle_extras')) {
            return;
        }

        foreach (['stocking_balance', 'stock_provision'] as $column) {
            if (! Schema::hasColumn('vehicle_extras', $column)) {
                continue;
            }

            DB::table('vehicle_extras')
                ->whereNotNull($column)
                ->whereRaw("TRIM({$column}) = ''")
                ->update([$column => null]);
        }
    }

    public function down(): void
    {
        // Empty legacy money values intentionally remain normalized as NULL.
    }
};
