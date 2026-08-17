<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vat_types') || Schema::hasColumn('vat_types', 'include_in_tax_report')) {
            return;
        }

        Schema::table('vat_types', function (Blueprint $table): void {
            $table->boolean('include_in_tax_report')
                ->default(true)
                ->after('parts_type');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('vat_types') || ! Schema::hasColumn('vat_types', 'include_in_tax_report')) {
            return;
        }

        Schema::table('vat_types', function (Blueprint $table): void {
            $table->dropColumn('include_in_tax_report');
        });
    }
};
