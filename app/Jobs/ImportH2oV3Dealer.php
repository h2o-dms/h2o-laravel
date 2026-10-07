<?php

namespace App\Jobs;

use App\Admin\Imports\H2oV3Importer;
use App\Admin\Imports\H2oV3Package;
use App\Models\Dealer;
use App\Models\DealerImport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ImportH2oV3Dealer implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1200;

    public function __construct(public readonly int $importId)
    {
        $this->onConnection('integrations-long')->onQueue('integrations-long');
    }

    public function handle(H2oV3Package $package, H2oV3Importer $importer): void
    {
        try {
            DB::transaction(function () use ($package, $importer): void {
                $import = DealerImport::query()->lockForUpdate()->findOrFail($this->importId);
                if ($import->status !== 'queued') {
                    return;
                }
                $dealer = Dealer::query()->lockForUpdate()->findOrFail($import->dealer_id);
                if ($dealer->status !== 'active') {
                    throw ValidationException::withMessages(['package' => 'The selected dealer is no longer active.']);
                }
                $path = Storage::disk('local')->path($import->package_path);
                if (! is_file($path) || ! hash_equals($import->fingerprint, hash_file('sha256', $path))) {
                    throw ValidationException::withMessages(['package' => 'The uploaded package is missing or changed. Upload it again.']);
                }
                $decoded = $package->read($path);
                $package->validateDestination($dealer, $decoded['modules']);
                $import->update(['status' => 'running', 'started_at' => now()]);
                $result = $importer->import($dealer, $decoded['modules'], $import);
                $import->update(['status' => 'completed', 'result' => $result, 'completed_at' => now(), 'error' => null]);
            });
        } catch (\Throwable $exception) {
            $message = $exception instanceof ValidationException ? implode(' ', array_merge(...array_values($exception->errors()))) : 'The import failed and all data changes were rolled back. Review the package structure before retrying.';
            DealerImport::query()->whereKey($this->importId)->whereIn('status', ['queued', 'running'])->update(['status' => 'failed', 'error' => mb_substr($message, 0, 2000), 'completed_at' => now()]);
            Log::error('Dealer import rolled back.', ['import_id' => $this->importId, 'exception_class' => $exception::class]);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        DealerImport::query()->whereKey($this->importId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed', 'error' => 'The import worker stopped. All uncommitted data changes were rolled back; the package can be retried.', 'completed_at' => now(),
        ]);
    }
}
