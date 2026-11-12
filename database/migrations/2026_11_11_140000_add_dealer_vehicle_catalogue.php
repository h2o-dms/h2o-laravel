<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('models', function (Blueprint $table): void {
            $table->integer('dealer_id')->nullable()->index();
        });

        Schema::table('dealers', function (Blueprint $table): void {
            $table->json('vehicle_catalogue_types')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('models')->whereNotNull('dealer_id')->exists() || DB::table('dealers')->whereNotNull('vehicle_catalogue_types')->exists()) {
            throw new RuntimeException('Dealer vehicle catalogue data must be preserved before rolling back.');
        }

        Schema::table('dealers', fn (Blueprint $table) => $table->dropColumn('vehicle_catalogue_types'));
        Schema::table('models', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id']);
            $table->dropColumn('dealer_id');
        });
    }
};
