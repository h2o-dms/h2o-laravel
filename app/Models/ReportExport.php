<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class ReportExport extends Model
{
    use Prunable;

    public const TIMEOUT = 600;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $attributes = ['status' => 'queued', 'processed_rows' => 0, 'truncated' => false];

    protected function casts(): array
    {
        return ['definition' => 'array', 'from_date' => 'date', 'to_date' => 'date', 'truncated' => 'boolean',
            'started_at' => 'datetime', 'finished_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function expireStalled(): void
    {
        if ($this->status === 'processing' && $this->started_at?->lt(now('UTC')->subSeconds(self::TIMEOUT + 60))) {
            $changed = self::query()->whereKey($this->id)->where('status', 'processing')->update([
                'status' => 'failed', 'finished_at' => now('UTC'), 'error' => 'CSV generation exceeded its time or memory limit. Generate the file again with a shorter period.',
            ]);
            if ($changed && $this->path) {
                Storage::disk('local')->delete($this->path);
            }
            $this->refresh();
        }
    }

    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<=', now('UTC'));
    }

    protected function pruning(): void
    {
        if ($this->path && Storage::disk('local')->exists($this->path) && ! Storage::disk('local')->delete($this->path)) {
            throw new RuntimeException('Unable to delete expired report export.');
        }
    }
}
