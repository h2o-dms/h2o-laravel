<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dealers', 'dashboard_settings')) {
            Schema::table('dealers', function (Blueprint $table): void {
                $table->string('dashboard_settings', 2000)->default('{}');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('dealers', 'dashboard_settings')) {
            Schema::table('dealers', function (Blueprint $table): void {
                $table->dropColumn('dashboard_settings');
            });
        }
    }
};
