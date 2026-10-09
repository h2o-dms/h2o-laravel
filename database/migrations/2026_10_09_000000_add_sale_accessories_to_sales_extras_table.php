<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_extras') || Schema::hasColumn('sales_extras', 'sale_accessories')) {
            return;
        }

        Schema::table('sales_extras', function (Blueprint $table): void {
            $table->longText('sale_accessories')->nullable()->after('sale_costs');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_extras') && Schema::hasColumn('sales_extras', 'sale_accessories')) {
            Schema::table('sales_extras', fn (Blueprint $table) => $table->dropColumn('sale_accessories'));
        }
    }
};
