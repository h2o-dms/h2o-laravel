<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['purchase_margin', 'sales_margin', 'purchase_qualifying', 'sales_qualifying'] as $context) {
            $column = 'legacy_xero_'.$context.'_code';
            if (! Schema::hasColumn('vehicle_types', $column)) {
                Schema::table('vehicle_types', fn (Blueprint $table) => $table->string($column, 100)->nullable());
            }
        }
    }

    public function down(): void
    {
        Schema::table('vehicle_types', fn (Blueprint $table) => $table->dropColumn(['legacy_xero_purchase_margin_code', 'legacy_xero_sales_margin_code', 'legacy_xero_purchase_qualifying_code', 'legacy_xero_sales_qualifying_code']));
    }
};
