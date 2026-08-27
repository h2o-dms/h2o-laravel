<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts_sales', function (Blueprint $table): void {
            if (! Schema::hasColumn('parts_sales', 'legacy_document_type')) {
                $table->string('legacy_document_type', 32)->nullable();
            }

            if (! Schema::hasColumn('parts_sales', 'legacy_credited_sale_id')) {
                $table->integer('legacy_credited_sale_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['legacy_document_type', 'legacy_credited_sale_id'],
            fn (string $column): bool => Schema::hasColumn('parts_sales', $column),
        ));

        if ($columns !== []) {
            Schema::table('parts_sales', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
