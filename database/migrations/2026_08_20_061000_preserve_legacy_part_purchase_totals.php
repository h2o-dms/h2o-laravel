<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->decimal('legacy_net_total', 14, 2)->nullable()->after('legacy_xero_reference');
            $table->decimal('legacy_vat_total', 14, 2)->nullable()->after('legacy_net_total');
        });
    }

    public function down(): void
    {
        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->dropColumn(['legacy_net_total', 'legacy_vat_total']);
        });
    }
};
