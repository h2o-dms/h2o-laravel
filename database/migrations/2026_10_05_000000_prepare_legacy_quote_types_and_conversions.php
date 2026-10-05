<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('quotes', 'type')) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->string('type', 10)->default('sales');
            });
        }

        if (! Schema::hasColumn('quotes', 'converted_type')) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->string('converted_type', 10)->nullable();
            });
        }

        if (! Schema::hasColumn('quotes', 'converted_id')) {
            Schema::table('quotes', function (Blueprint $table): void {
                // Legacy targets vary by converted_type: sale, job or parts.
                $table->integer('converted_id')->nullable();
            });
        }

        if (! Schema::hasColumn('quotes', 'trade_in')) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->text('trade_in')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['type', 'converted_type', 'converted_id', 'trade_in'] as $column) {
            if (Schema::hasColumn('quotes', $column)) {
                Schema::table('quotes', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
