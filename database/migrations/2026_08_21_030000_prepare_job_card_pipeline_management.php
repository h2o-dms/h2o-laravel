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

        $jobCards = DB::table('job_card_pipelines');
        if (Schema::hasColumn('job_card_pipelines', 'entity')) {
            $jobCards->where('entity', 'jobcard');
        }

        (clone $jobCards)
            ->where('status', 'active')
            ->where(fn ($query) => $query
                ->whereNull('job_status')
                ->orWhere('job_status', '!=', 'active'))
            ->update(['job_status' => 'active']);

        (clone $jobCards)
            ->where('status', '!=', 'active')
            ->update(['is_default' => false]);

        $dealerIds = (clone $jobCards)
            ->where('status', 'active')
            ->distinct()
            ->orderBy('dealer_id')
            ->pluck('dealer_id');

        foreach ($dealerIds as $dealerId) {
            $pipelines = (clone $jobCards)
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->orderBy('id')
                ->get(['id', 'is_default']);
            $defaultIds = $pipelines
                ->where('is_default', true)
                ->pluck('id');
            $defaultId = $defaultIds->first() ?? $pipelines->first()?->id;

            (clone $jobCards)
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->update(['is_default' => false]);

            if ($defaultId) {
                (clone $jobCards)
                    ->where('id', $defaultId)
                    ->update(['is_default' => true]);
            }
        }
    }

    public function down(): void {}
};
