<?php

namespace App\Console\Commands;

use App\Jobs\GenerateGowanExport;
use App\Models\Dealer;
use App\Models\GowanExport;
use App\Models\GowanSetting;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Ramsey\Uuid\Uuid;

final class ScheduleGowanExports extends Command
{
    protected $signature = 'gowan:schedule {--date= : Dealer local run date (YYYY-MM-DD)}';

    protected $description = 'Queue configured daily customer and Sunday weekly Gowan CSV exports';

    public function handle(): int
    {
        $value = $this->option('date');
        if ($value && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! CarbonImmutable::hasFormat($value, 'Y-m-d'))) {
            $this->error('Use a valid date in YYYY-MM-DD format.');

            return self::FAILURE;
        }
        $date = $value ? CarbonImmutable::parse($value, config('h2o.display_timezone')) : CarbonImmutable::now(config('h2o.display_timezone'));
        foreach (GowanSetting::query()->where('enabled', true)->where('scheduled', true)->lazyById() as $setting) {
            if (! Dealer::query()->whereKey($setting->dealer_id)->where('status', 'active')->exists()) {
                continue;
            }
            $periods = [['customers', $date->subDay(), $date->subDay()]];
            if ($date->isSunday()) {
                foreach (['parts', 'labour', 'time'] as $dataset) {
                    $periods[] = [$dataset, $date->subDays(6), $date->subDay()];
                }
            }
            foreach ($periods as [$dataset, $from, $to]) {
                $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'h2o:gowan:'.$setting->dealer_id.':'.$dataset.':'.$from->toDateString().':'.$to->toDateString())->toString();
                $export = GowanExport::query()->firstOrCreate(['request_uuid' => $uuid], ['dealer_id' => $setting->dealer_id,
                    'dataset' => $dataset, 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(), 'settings_snapshot' => $setting->snapshot()]);
                if ($export->wasRecentlyCreated) {
                    GenerateGowanExport::dispatch($export->id, $setting->sftp_enabled);
                }
            }
        }
        $this->info('Configured Gowan exports queued.');

        return self::SUCCESS;
    }
}
