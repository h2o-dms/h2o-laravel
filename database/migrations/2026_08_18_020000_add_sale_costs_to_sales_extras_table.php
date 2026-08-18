<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_extras') || Schema::hasColumn('sales_extras', 'sale_costs')) {
            return;
        }

        Schema::table('sales_extras', function (Blueprint $table): void {
            $table->string('sale_costs', 1000)->default('{}');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sales_extras') || ! Schema::hasColumn('sales_extras', 'sale_costs')) {
            return;
        }

        Schema::table('sales_extras', function (Blueprint $table): void {
            $table->dropColumn('sale_costs');
        });
    }
};
