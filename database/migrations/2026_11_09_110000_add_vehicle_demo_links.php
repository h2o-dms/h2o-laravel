<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sales', 'demo')) {
            Schema::table('sales', fn (Blueprint $table) => $table->boolean('demo')->default(false));
        }
        if (! Schema::hasColumn('vehicle_extras', 'demo_source_id')) {
            Schema::table('vehicle_extras', fn (Blueprint $table) => $table->unsignedInteger('demo_source_id')->default(0)->index());
        }
    }

    public function down(): void
    {
        Schema::table('vehicle_extras', fn (Blueprint $table) => $table->dropColumn('demo_source_id'));
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('demo'));
    }
};
