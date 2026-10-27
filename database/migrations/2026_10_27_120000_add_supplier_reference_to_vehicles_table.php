<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('vehicles', 'supplier_reference')) {
            Schema::table('vehicles', fn (Blueprint $table) => $table->string('supplier_reference', 255)->nullable()->after('supplier_name'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicles', 'supplier_reference')) {
            Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('supplier_reference'));
        }
    }
};
