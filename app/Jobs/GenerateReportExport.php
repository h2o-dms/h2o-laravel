<?php

namespace App\Jobs;

use App\Analytics\DateRange;
use App\Models\Report;
use App\Models\ReportExport;
use App\Models\User;
use App\Reports\ReportCsv;
use App\Reports\ReportRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class GenerateReportExport implements ShouldQueue
{
    use Queueable;

    public int $timeout = ReportExport::TIMEOUT;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public string $exportId)
    {
        $this->onConnection('reports');
        $this->onQueue('reports');
    }

    public function handle(ReportRunner $runner, ReportCsv $csv): void
    {
        $export = ReportExport::query()->find($this->exportId);
        if (! $export || ! ReportExport::query()->whereKey($this->exportId)->where('status', 'queued')->update([
            'status' => 'processing', 'started_at' => now('UTC'), 'error' => null,
        ])) {
            return;
        }
        $disk = Storage::disk('local');
        $path = 'report-exports/'.$export->dealer_id.'/'.$export->id.'.csv';
        $stream = null;
        try {
            $user = User::query()->find($export->user_id);
            $liveReport = Report::query()->where('dealer_id', $export->dealer_id)->where('status', '!=', 'deleted')->find($export->report_id);
            if (! $user?->canAccessApp() || ! $liveReport || ! Gate::forUser($user)->allows('view', $liveReport) || $export->expires_at->isPast()) {
                throw new RuntimeException('The report export is no longer available or permitted.');
            }
            $definition = $export->definition;
            $report = new Report($definition['report']);
            $range = DateRange::make($export->from_date->toDateString(), $export->to_date->toDateString(), $definition['timezone']);
            $result = $runner->export($report, $definition['from'], $definition['to'], fixedRange: $range);
            $export->update(['total_rows' => $result['total'], 'truncated' => $result['truncated'], 'path' => $path]);
            if (! $disk->makeDirectory(dirname($path))) {
                throw new RuntimeException('Unable to create report export directory.');
            }
            $stream = fopen($disk->path($path), 'wb');
            if (! $stream) {
                throw new RuntimeException('Unable to create report export file.');
            }
            if (! $disk->setVisibility($path, 'private')) {
                throw new RuntimeException('Unable to protect report export file.');
            }
            $count = $csv->write($stream, $result, function (int $rows) use ($export): void {
                if (! ReportExport::query()->whereKey($export->id)->where('status', 'processing')->update(['processed_rows' => $rows])) {
                    throw new RuntimeException('Report export is no longer active.');
                }
            });
            if (! fflush($stream)) {
                throw new RuntimeException('Unable to finish report export file.');
            }
            fclose($stream);
            $stream = null;
            if (! ReportExport::query()->whereKey($export->id)->where('status', 'processing')->update([
                'status' => 'ready', 'processed_rows' => $count, 'finished_at' => now('UTC'), 'expires_at' => now('UTC')->addDay(),
            ])) {
                $disk->delete($path);
            }
        } catch (Throwable $exception) {
            if (is_resource($stream)) {
                fclose($stream);
                $stream = null;
            }
            $disk->delete($path);
            $this->failed($exception);

            throw $exception;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        $export = ReportExport::query()->whereKey($this->exportId)->where('status', '!=', 'ready')->first();
        if ($export) {
            if ($export->path) {
                Storage::disk('local')->delete($export->path);
            }
            $export->update(['status' => 'failed', 'finished_at' => now('UTC'),
                'error' => 'CSV generation did not complete. Check your report access or try a shorter period.']);
        }
    }
}
