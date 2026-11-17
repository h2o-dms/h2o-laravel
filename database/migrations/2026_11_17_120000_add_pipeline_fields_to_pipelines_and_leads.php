<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_card_pipelines', function (Blueprint $table): void {
            if (! Schema::hasColumn('job_card_pipelines', 'entity')) {
                $table->string('entity', 20)->default('jobcard');
            }
            if (! Schema::hasColumn('job_card_pipelines', 'board')) {
                $table->string('board', 20)->nullable();
            }
            if (! Schema::hasColumn('job_card_pipelines', 'colour')) {
                $table->string('colour', 7)->nullable();
            }
            if (! Schema::hasColumn('job_card_pipelines', 'display_order')) {
                $table->integer('display_order')->default(0);
            }
        });

        Schema::table('leads', function (Blueprint $table): void {
            if (! Schema::hasColumn('leads', 'pipeline_id')) {
                $table->integer('pipeline_id')->nullable();
            }
            if (! Schema::hasColumn('leads', 'pipeline_order')) {
                $table->integer('pipeline_order')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn(['pipeline_id', 'pipeline_order']));
        Schema::table('job_card_pipelines', fn (Blueprint $table) => $table->dropColumn(['entity', 'board', 'colour', 'display_order']));
    }
};
