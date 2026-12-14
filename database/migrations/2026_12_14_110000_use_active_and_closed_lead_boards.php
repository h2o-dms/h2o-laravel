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
                'status' => 'closed', 'converted_at' => DB::raw('COALESCE(converted_at, updated_at, created_date)'),
            ]);
            $pipelines = DB::table('job_card_pipelines')->where('entity', 'lead');
            (clone $pipelines)->where('board', 'open')->update(['board' => 'active']);
            $pipelines->where('board', 'converted')->update(['board' => 'closed', 'is_default' => false]);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('leads')->where('status', 'closed')->whereNotNull('converted_at')->update(['status' => 'converted']);
            DB::table('leads')->where('status', 'active')->update(['status' => 'open']);
            $pipelines = DB::table('job_card_pipelines')->where('entity', 'lead');
            (clone $pipelines)->where('board', 'active')->update(['board' => 'open']);
            $pipelines->where('board', 'closed')->whereRaw('LOWER(name) = ?', ['converted'])
                ->update(['board' => 'converted', 'is_default' => true]);
        });
    }
};
