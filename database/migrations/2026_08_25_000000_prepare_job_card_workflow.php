<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('job_cards')
            ->whereNotNull('job_card_pipeline_id')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('job_card_pipelines')
                    ->whereColumn('job_card_pipelines.id', 'job_cards.job_card_pipeline_id');
            })
            ->update(['job_card_pipeline_id' => null]);

        Schema::table('job_cards', function (Blueprint $table): void {
            $table->index(['dealer_id', 'number'], 'job_cards_dealer_number_index');
            $table->index(
                ['dealer_id', 'status', 'archived', 'date'],
                'job_cards_dealer_status_date_index',
            );
            $table->foreign('job_card_pipeline_id', 'job_cards_pipeline_id_foreign')
                ->references('id')
                ->on('job_card_pipelines')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('schedules', function (Blueprint $table): void {
            $table->index(
                ['dealer_id', 'job_id', 'status'],
                'schedules_dealer_job_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table): void {
            $table->dropIndex('schedules_dealer_job_status_index');
        });

        Schema::table('job_cards', function (Blueprint $table): void {
            $table->dropForeign('job_cards_pipeline_id_foreign');
            $table->dropIndex('job_cards_dealer_status_date_index');
            $table->dropIndex('job_cards_dealer_number_index');
        });
    }
};
