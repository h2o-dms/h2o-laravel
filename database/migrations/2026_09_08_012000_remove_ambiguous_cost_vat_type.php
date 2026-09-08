<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('costs', function (Blueprint $table): void {
            $table->dropForeign('costs_vat_type_foreign');
            $table->dropIndex('costs_vat_type_index');
            $table->dropColumn('vat_type_id');
        });
    }

    public function down(): void
    {
        Schema::table('costs', function (Blueprint $table): void {
            $table->integer('vat_type_id')->nullable()->after('vat_rate');
            $table->index('vat_type_id', 'costs_vat_type_index');
            $table->foreign('vat_type_id', 'costs_vat_type_foreign')
                ->references('id')->on('vat_types')->nullOnDelete();
        });

        DB::statement(<<<'SQL'
UPDATE costs
SET vat_type_id = COALESCE(sales_vat_type_id, purchase_vat_type_id, overhead_vat_type_id)
SQL);
    }
};
