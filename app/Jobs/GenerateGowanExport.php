<?php

namespace App\Jobs;

use App\Integrations\Gowan\GowanCsv;
use App\Integrations\Gowan\GowanDelivery;
use App\Models\GowanExport;
use App\Models\GowanSetting;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class GenerateGowanExport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $exportId, public bool $deliver = false)
    {
        $this->onConnection('integrations-long');
        $this->onQueue('integrations-long');
    }

    public function handle(GowanCsv $csv, GowanDelivery $delivery): void
    {
        Cache::lock('gowan-export:'.$this->exportId, 1860)->get(function () use ($csv, $delivery): void {
            $export = GowanExport::query()->findOrFail($this->exportId);
            if ($export->status === 'ready') {
                return;
            }
            $export->update(['status' => 'processing', 'error' => null]);
            $stream = tmpfile();
            if (! $stream) {
                throw new RuntimeException('Unable to allocate export file.');
            }
            try {
                $rows = 0;
                foreach ($csv->rows($export) as $row) {
                    if (fputcsv($stream, $row, ',', '"', '', "\r\n") === false) {
                        throw new RuntimeException('Unable to write CSV.');
                    }
                    $rows++;
                }
                rewind($stream);
                $hash = hash_init('sha256');
                hash_update_stream($hash, $stream);
                $sha256 = hash_final($hash);
                rewind($stream);
                $path = 'gowan/'.$export->dealer_id.'/'.$export->request_uuid.'.csv';
                if (! Storage::disk('local')->put($path, $stream)) {
                    throw new RuntimeException('Unable to save CSV.');
                }
                $export->update(['status' => 'ready', 'path' => $path, 'sha256' => $sha256, 'row_count' => max(0, $rows - 1)]);
            } catch (Throwable $exception) {
                $export->update(['status' => 'failed', 'error' => 'CSV generation failed. Review the application log before trying again.']);
                report($exception);

                return;
            } finally {
                fclose($stream);
            }
            if ($this->deliver && GowanSetting::query()->where('dealer_id', $export->dealer_id)->where('enabled', true)->where('scheduled', true)->where('sftp_enabled', true)->exists()) {
                $delivery->send($export);
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        GowanExport::query()->whereKey($this->exportId)->where('status', '!=', 'ready')->update([
            'status' => 'failed', 'error' => 'CSV generation did not complete. Generate the file again after reviewing the worker log.',
        ]);
    }
}
