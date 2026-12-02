<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealer_lift_history', fn (Blueprint $table) => $table->integer('recorded_by')->nullable()->change());
    }

    public function down(): void
    {
        DB::table('dealer_lift_history')->whereNull('recorded_by')->update(['recorded_by' => 0]);
        Schema::table('dealer_lift_history', fn (Blueprint $table) => $table->integer('recorded_by')->nullable(false)->change());
    }
};
