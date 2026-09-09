<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('target_fields')) {
            return;
        }

        DB::table('target_fields')->upsert([
            ['id' => 1, 'name' => 'Units Sold', 'type' => 'sales', 'unit' => 'units', 'calculation' => 'sum', 'status' => 'active'],
            ['id' => 2, 'name' => 'Average Profit', 'type' => 'sales', 'unit' => 'currency', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 3, 'name' => 'Turnover', 'type' => 'sales', 'unit' => 'currency', 'calculation' => 'sum', 'status' => 'active'],
            ['id' => 4, 'name' => 'Hours Sold', 'type' => 'service', 'unit' => 'hours', 'calculation' => 'sum', 'status' => 'active'],
            ['id' => 5, 'name' => 'Labour Rate', 'type' => 'service', 'unit' => 'currency', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 6, 'name' => 'Parts Sold Per Hour', 'type' => 'service', 'unit' => 'units', 'calculation' => 'mean', 'status' => 'active'],
        ], ['id'], ['name', 'type', 'unit', 'calculation', 'status']);
    }

    public function down(): void
    {
        // Canonical lookup rows are retained because imported targets may reference them.
    }
};
