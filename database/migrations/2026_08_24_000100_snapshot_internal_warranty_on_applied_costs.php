<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('applied_costs', 'is_internal_warranty_snapshot')) {
            Schema::table('applied_costs', function (Blueprint $table): void {
                $table->boolean('is_internal_warranty_snapshot')
                    ->default(false)
                    ->after('cost_category_snapshot');
            });
        }

        DB::table('applied_costs')
            ->whereIn('cost_id', DB::table('costs')
                ->select('id')
                ->where('is_internal_warranty', true))
            ->update(['is_internal_warranty_snapshot' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('applied_costs', 'is_internal_warranty_snapshot')) {
            Schema::table('applied_costs', function (Blueprint $table): void {
                $table->dropColumn('is_internal_warranty_snapshot');
            });
        }
    }
};
