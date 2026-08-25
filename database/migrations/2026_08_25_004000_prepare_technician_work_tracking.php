<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('schedule_time_logs', 'event_id')) {
            Schema::table('schedule_time_logs', function (Blueprint $table): void {
                $table->renameColumn('event_id', 'job_card_id');
            });
        }

        DB::table('schedule_time_logs')
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('job_cards')
                ->whereColumn('job_cards.id', 'schedule_time_logs.job_card_id'))
            ->orWhereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('users')
                ->whereColumn('users.id', 'schedule_time_logs.user_id'))
            ->delete();

        DB::table('schedule_time_logs')
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('users')
                ->whereColumn('users.id', 'schedule_time_logs.updated_by_id'))
            ->update(['updated_by_id' => DB::raw('user_id')]);

        Schema::table('schedule_time_logs', function (Blueprint $table): void {
            $table->index(['user_id', 'end'], 'schedule_time_logs_user_open_index');
            $table->index(['job_card_id', 'user_id', 'id'], 'schedule_time_logs_job_user_index');
            $table->foreign('job_card_id', 'schedule_time_logs_job_card_id_foreign')
                ->references('id')->on('job_cards')->cascadeOnDelete();
            $table->foreign('user_id', 'schedule_time_logs_user_id_foreign')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('updated_by_id', 'schedule_time_logs_updated_by_id_foreign')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('schedule_time_logs', function (Blueprint $table): void {
            $table->dropForeign('schedule_time_logs_job_card_id_foreign');
            $table->dropForeign('schedule_time_logs_user_id_foreign');
            $table->dropForeign('schedule_time_logs_updated_by_id_foreign');
            $table->dropIndex('schedule_time_logs_user_open_index');
            $table->dropIndex('schedule_time_logs_job_user_index');
        });
    }
};
