<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('costs', 'is_internal_warranty')) {
            Schema::table('costs', function (Blueprint $table): void {
                $table->boolean('is_internal_warranty')->default(false)->after('xero_code');
            });
        }

    }

    public function down(): void
    {
        if (Schema::hasColumn('costs', 'is_internal_warranty')) {
            Schema::table('costs', function (Blueprint $table): void {
                $table->dropColumn('is_internal_warranty');
            });
        }
    }
};
