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

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE target_fields MODIFY unit ENUM('units','currency','hours','percentage','days') NOT NULL");
        }

        DB::table('target_fields')->upsert([
            ['id' => 7, 'name' => 'Efficiency', 'type' => 'service', 'unit' => 'percentage', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 8, 'name' => 'Productivity', 'type' => 'service', 'unit' => 'percentage', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 9, 'name' => 'Utilisation', 'type' => 'service', 'unit' => 'percentage', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 10, 'name' => 'Capacity Utilisation', 'type' => 'service', 'unit' => 'percentage', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 11, 'name' => 'Counter Part Sales', 'type' => 'service', 'unit' => 'currency', 'calculation' => 'sum', 'status' => 'active'],
            ['id' => 12, 'name' => 'Finance Subsidy Per Deal', 'type' => 'sales', 'unit' => 'currency', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 13, 'name' => 'Average Days In Stock', 'type' => 'sales', 'unit' => 'days', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 14, 'name' => 'Finance Penetration', 'type' => 'sales', 'unit' => 'percentage', 'calculation' => 'mean', 'status' => 'active'],
            ['id' => 15, 'name' => 'Average Retail Profit', 'type' => 'sales', 'unit' => 'currency', 'calculation' => 'mean', 'status' => 'active'],
        ], ['id'], ['name', 'type', 'unit', 'calculation', 'status']);
    }

    public function down(): void
    {
        // Retain canonical lookup rows because imported targets may reference them.
    }
};
