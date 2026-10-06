<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('job_card_work_categories', 'billing_category')) {
            Schema::table('job_card_work_categories', fn (Blueprint $table) => $table->string('billing_category', 50)->nullable());
        }
        DB::table('job_card_work_categories')->whereNotNull('legacy_dealer_id')->whereNull('dealer_id')->update(['dealer_id' => DB::raw('legacy_dealer_id')]);
        if (! Schema::hasColumn('job_cards', 'closed_work_category_id')) {
            Schema::table('job_cards', fn (Blueprint $table) => $table->unsignedBigInteger('closed_work_category_id')->nullable()->index());
        }
    }

    public function down(): void
    {
        Schema::table('job_cards', fn (Blueprint $table) => $table->dropColumn('closed_work_category_id'));
        Schema::table('job_card_work_categories', fn (Blueprint $table) => $table->dropColumn('billing_category'));
    }
};
