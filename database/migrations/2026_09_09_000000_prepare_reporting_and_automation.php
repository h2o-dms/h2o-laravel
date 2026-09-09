<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->integer('created_by_user_id')->nullable()->after('created_by');
            $table->text('description')->nullable()->after('title');
            $table->boolean('is_system')->default(false)->after('status');
            $table->timestamp('updated_at')->nullable()->after('share');
            $table->index(['dealer_id', 'status', 'section'], 'reports_dealer_status_section_index');
            $table->foreign('created_by_user_id', 'reports_created_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });

        DB::table('reports')->orderBy('id')->chunkById(250, function ($reports): void {
            foreach ($reports as $report) {
                $userId = DB::table('users')
                    ->where('dealer_id', $report->dealer_id)
                    ->where('name', $report->created_by)
                    ->value('id');

                DB::table('reports')->where('id', $report->id)->update([
                    'created_by_user_id' => $userId,
                    'updated_at' => $report->created_date,
                ]);
            }
        });

        Schema::table('automations', function (Blueprint $table): void {
            $table->integer('created_by_user_id')->nullable()->after('dealer_id');
            $table->timestamp('last_run_at')->nullable()->after('actions');
            $table->text('last_error')->nullable()->after('last_run_at');
            $table->timestamps();
            $table->index(['dealer_id', 'status', 'section'], 'automations_dealer_status_section_index');
            $table->foreign('created_by_user_id', 'automations_created_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('automation_runs', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('automation_id');
            $table->string('trigger', 80);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('dedupe_key', 190)->nullable();
            $table->boolean('matched')->default(false);
            $table->string('status', 35)->default('pending');
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['automation_id', 'dedupe_key'], 'automation_runs_dedupe_unique');
            $table->index(['dealer_id', 'created_at'], 'automation_runs_dealer_created_index');
            $table->foreign('dealer_id')->references('id')->on('dealers')->cascadeOnDelete();
            $table->foreign('automation_id')->references('id')->on('automations')->cascadeOnDelete();
        });

        Schema::create('automation_scheduled_actions', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('automation_id');
            $table->unsignedBigInteger('automation_run_id')->nullable();
            $table->string('action', 80);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('dedupe_key', 190);
            $table->json('payload');
            $table->timestamp('due_at');
            $table->string('status', 35)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('executed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique('dedupe_key');
            $table->index(['status', 'due_at'], 'automation_actions_status_due_index');
            $table->index(['subject_type', 'subject_id', 'status'], 'automation_actions_subject_status_index');
            $table->foreign('dealer_id')->references('id')->on('dealers')->cascadeOnDelete();
            $table->foreign('automation_id')->references('id')->on('automations')->cascadeOnDelete();
            $table->foreign('automation_run_id')->references('id')->on('automation_runs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_scheduled_actions');
        Schema::dropIfExists('automation_runs');

        Schema::table('automations', function (Blueprint $table): void {
            $table->dropForeign('automations_created_by_user_id_foreign');
            $table->dropIndex('automations_dealer_status_section_index');
            $table->dropColumn([
                'created_by_user_id', 'last_run_at', 'last_error', 'created_at', 'updated_at',
            ]);
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->dropForeign('reports_created_by_user_id_foreign');
            $table->dropIndex('reports_dealer_status_section_index');
            $table->dropColumn(['created_by_user_id', 'description', 'is_system', 'updated_at']);
        });
    }
};
