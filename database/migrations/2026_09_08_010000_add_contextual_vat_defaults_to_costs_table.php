<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('costs', function (Blueprint $table): void {
            $table->integer('purchase_vat_type_id')->nullable()->after('vat_type_id');
            $table->integer('sales_vat_type_id')->nullable()->after('purchase_vat_type_id');
            $table->integer('overhead_vat_type_id')->nullable()->after('sales_vat_type_id');

            $table->index('purchase_vat_type_id', 'costs_purchase_vat_type_index');
            $table->index('sales_vat_type_id', 'costs_sales_vat_type_index');
            $table->index('overhead_vat_type_id', 'costs_overhead_vat_type_index');
            $table->foreign('purchase_vat_type_id', 'costs_purchase_vat_type_foreign')
                ->references('id')->on('vat_types')->nullOnDelete();
            $table->foreign('sales_vat_type_id', 'costs_sales_vat_type_foreign')
                ->references('id')->on('vat_types')->nullOnDelete();
            $table->foreign('overhead_vat_type_id', 'costs_overhead_vat_type_foreign')
                ->references('id')->on('vat_types')->nullOnDelete();
        });

        Schema::table('applied_costs', function (Blueprint $table): void {
            $table->integer('vat_type_id')->nullable()->after('vat_rate');
            $table->index('vat_type_id', 'applied_costs_vat_type_index');
            $table->foreign('vat_type_id', 'applied_costs_vat_type_foreign')
                ->references('id')->on('vat_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('applied_costs', function (Blueprint $table): void {
            $table->dropForeign('applied_costs_vat_type_foreign');
            $table->dropIndex('applied_costs_vat_type_index');
            $table->dropColumn('vat_type_id');
        });

        Schema::table('costs', function (Blueprint $table): void {
            $table->dropForeign('costs_purchase_vat_type_foreign');
            $table->dropForeign('costs_sales_vat_type_foreign');
            $table->dropForeign('costs_overhead_vat_type_foreign');
            $table->dropIndex('costs_purchase_vat_type_index');
            $table->dropIndex('costs_sales_vat_type_index');
            $table->dropIndex('costs_overhead_vat_type_index');
            $table->dropColumn([
                'purchase_vat_type_id',
                'sales_vat_type_id',
                'overhead_vat_type_id',
            ]);
        });
    }
};
