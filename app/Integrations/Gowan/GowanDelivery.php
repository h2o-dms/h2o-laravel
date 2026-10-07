<?php

namespace App\Integrations\Gowan;

use App\Models\GowanExport;
use App\Models\GowanSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class GowanDelivery
{
    public static function configured(): bool
    {
        return filled(config('filesystems.disks.gowan.host')) && filled(config('filesystems.disks.gowan.username'))
            && filled(config('filesystems.disks.gowan.hostFingerprint'))
            && (filled(config('filesystems.disks.gowan.password')) || filled(config('filesystems.disks.gowan.privateKey')));
    }

    public function send(GowanExport $export): void
    {
        $lock = Cache::lock('gowan-delivery:'.$export->id, 180);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['export' => 'Delivery is already in progress.']);
        }
        $stream = null;
        try {
            $export->refresh();
            if ($export->delivery_status === 'sent') {
                return;
            }
            $settings = GowanSetting::query()->where('dealer_id', $export->dealer_id)->first();
            if (! $settings?->enabled || ! $settings->sftp_enabled || ! self::configured() || $export->status !== 'ready') {
                throw ValidationException::withMessages(['export' => 'Enable Gowan and SFTP and configure the server credentials before sending a completed export.']);
            }
            $stream = Storage::disk('local')->readStream($export->path);
            if (! is_resource($stream)) {
                throw ValidationException::withMessages(['export' => 'Export file is missing.']);
            }
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);
            if (! hash_equals($export->sha256, hash_final($hash))) {
                throw ValidationException::withMessages(['export' => 'Export file has changed. Generate a new export.']);
            }
            rewind($stream);
            $export->update(['delivery_status' => 'sending', 'error' => null]);
            $filename = $export->settings_snapshot['dealer_code'].'_'.$export->dataset.'_'.$export->from_date->format('Ymd').'_'.$export->to_date->format('Ymd').'_'.$export->request_uuid.'.csv';
            if (! Storage::disk('gowan')->put($filename, $stream)) {
                throw new \RuntimeException('SFTP write failed.');
            }
            $export->update(['delivery_status' => 'sent', 'delivered_at' => now('UTC')]);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $export->update(['delivery_status' => 'failed', 'error' => 'SFTP delivery failed. Retry sends the same file under the same name.']);
            report($exception);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            $lock->release();
        }
    }
}
