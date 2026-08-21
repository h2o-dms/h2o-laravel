<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_card_pipelines')) {
            return;
        }

        DB::table('job_card_pipelines')
            ->where('status', 'active')
            ->where(fn ($query) => $query
                ->whereNull('job_status')
                ->orWhere('job_status', '!=', 'active'))
            ->update(['job_status' => 'active']);

        DB::table('job_card_pipelines')
            ->where('status', '!=', 'active')
            ->update(['is_default' => false]);

        $dealerIds = DB::table('job_card_pipelines')
            ->where('status', 'active')
            ->distinct()
            ->orderBy('dealer_id')
            ->pluck('dealer_id');

        foreach ($dealerIds as $dealerId) {
            $pipelines = DB::table('job_card_pipelines')
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->orderBy('id')
                ->get(['id', 'is_default']);
            $defaultIds = $pipelines
                ->where('is_default', true)
                ->pluck('id');
            $defaultId = $defaultIds->first() ?? $pipelines->first()?->id;

            DB::table('job_card_pipelines')
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->update(['is_default' => false]);

            if ($defaultId) {
                DB::table('job_card_pipelines')
                    ->where('id', $defaultId)
                    ->update(['is_default' => true]);
            }
        }
    }

    public function down(): void {}
};
