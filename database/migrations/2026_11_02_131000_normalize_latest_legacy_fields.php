<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['purchase_margin', 'sales_margin', 'purchase_qualifying', 'sales_qualifying'] as $context) {
            DB::table('vehicle_types')->whereNotNull('legacy_xero_'.$context.'_code')->where('legacy_xero_'.$context.'_code', '!=', '')
                ->update(['xero_'.$context.'_code' => DB::raw('legacy_xero_'.$context.'_code')]);
        }
        DB::table('job_cards')->where('status', 'archived')->orderBy('id')->chunkById(500, function ($jobs): void {
            $latestLogs = DB::table('job_cards_logs as log')->join('job_cards as job', function ($join): void {
                $join->on('job.id', '=', 'log.job_card_id')->on('job.dealer_id', '=', 'log.dealer_id');
            })->whereIn('log.job_card_id', $jobs->pluck('id'))->where('log.event', 'archived')
                ->selectRaw('MAX(log.id) id')->groupBy('log.job_card_id');
            $logs = DB::table('job_cards_logs')->whereIn('id', $latestLogs)->get(['job_card_id', 'new_data'])->keyBy('job_card_id');
            foreach ($jobs as $job) {
                $data = $logs->get($job->id)?->new_data;
                $status = json_decode((string) $data, true)['jobStatus'] ?? null;
                if (! in_array($status, ['active', 'closed', 'awaiting approval', 'cancelled'], true)) {
                    $status = filled($job->xero_id) && $job->xero_id !== '00000000-0000-0000-0000-000000000000' ? 'closed' : 'active';
                }
                DB::table('job_cards')->where('id', $job->id)->update(['status' => $status, 'archived' => true]);
            }
        });
    }

    public function down(): void {}
};
