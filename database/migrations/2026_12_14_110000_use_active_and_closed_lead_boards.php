<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('leads')->whereIn('status', ['open', ''])->update(['status' => 'active']);
            DB::table('leads')->where('status', 'converted')->update([
                'status' => 'closed', 'pipeline_id' => null, 'pipeline_order' => 0,
                'converted_at' => DB::raw('COALESCE(converted_at, updated_at, created_date)'),
            ]);
            DB::table('job_card_pipelines')->where('entity', 'lead')->where('board', 'open')->update(['board' => 'active']);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('leads')->where('status', 'closed')->whereNotNull('converted_at')->update(['status' => 'converted']);
            DB::table('leads')->where('status', 'active')->update(['status' => 'open']);
            DB::table('job_card_pipelines')->where('entity', 'lead')->where('board', 'active')->update(['board' => 'open']);
        });
    }
};
