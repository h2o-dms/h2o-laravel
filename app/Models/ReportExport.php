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

    public static function definitionFor(Report $report, ?string $from, ?string $to, string $timezone, ?string $sort = null): array
    {
        return ['report' => $report->only(['id', 'dealer_id', 'title', 'description', 'section', 'fields', 'rules', 'share', 'is_system', 'created_by_user_id']),
            'from' => $from, 'to' => $to, 'timezone' => $timezone, ...($sort ? ['sort' => $sort] : [])];
    }

    public function matchesDefinition(array $definition, string $from, string $to): bool
    {
        return self::canonicalDefinition($this->definition) === self::canonicalDefinition($definition)
            && $this->from_date->toDateString() === $from && $this->to_date->toDateString() === $to;
    }

    private static function canonicalDefinition(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::canonicalDefinition($item);
            }
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    public function markFailed(string $message): void
    {
        self::query()->whereKey($this->id)->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'failed', 'finished_at' => now('UTC'), 'error' => $message,
        ]);
        $this->refresh();
        if ($this->status === 'failed' && $this->path) {
            Storage::disk('local')->delete($this->path);
        }
    }

    public function expireStalled(): void
    {
        if ($this->status === 'processing' && $this->started_at?->lt(now('UTC')->subSeconds(self::TIMEOUT + 60))) {
            $this->markFailed('CSV generation exceeded its time or memory limit. Generate the file again with a shorter period.');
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
