<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dealers', 'monthly_value')) {
            Schema::table('dealers', fn (Blueprint $table) => $table->decimal('monthly_value', 10, 2)->default(0));
        }
        foreach (['is_supplier_invoice', 'source_type', 'source_id'] as $column) {
            if (! Schema::hasColumn('applied_costs', $column)) {
                Schema::table('applied_costs', function (Blueprint $table) use ($column): void {
                    match ($column) {
                        'is_supplier_invoice' => $table->boolean($column)->default(false),
                        'source_type' => $table->string($column, 20)->default('manual'),
                        'source_id' => $table->integer($column)->default(0),
                    };
                });
            }
        }
        foreach (['xero_purchase_margin_code', 'xero_sales_margin_code', 'xero_purchase_qualifying_code', 'xero_sales_qualifying_code'] as $column) {
            if (! Schema::hasColumn('vehicle_types', $column)) {
                Schema::table('vehicle_types', fn (Blueprint $table) => $table->string($column, 100)->nullable());
            }
        }
        if (! Schema::hasColumn('overheads_transactions', 'transaction_type')) {
            Schema::table('overheads_transactions', fn (Blueprint $table) => $table->string('transaction_type', 35)->default('purchase'));
        }
    }

    public function down(): void
    {
        foreach ([
            'dealers' => ['monthly_value'],
            'applied_costs' => ['is_supplier_invoice', 'source_type', 'source_id'],
            'vehicle_types' => ['xero_purchase_margin_code', 'xero_sales_margin_code', 'xero_purchase_qualifying_code', 'xero_sales_qualifying_code'],
            'overheads_transactions' => ['transaction_type'],
        ] as $tableName => $columns) {
            $existing = array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn($tableName, $column)));
            if ($existing !== []) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($existing));
            }
        }
    }
};
