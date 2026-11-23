<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dealers', 'onboarding_pending')) {
            Schema::table('dealers', fn (Blueprint $table) => $table->boolean('onboarding_pending')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('dealers', fn (Blueprint $table) => $table->dropColumn('onboarding_pending'));
    }
};
