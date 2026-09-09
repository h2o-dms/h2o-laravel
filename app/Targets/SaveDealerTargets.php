<?php

namespace App\Targets;

use App\Models\Target;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveDealerTargets
{
    private const MONTH_NAMES = [
        1 => 'January',
        2 => 'February',
        3 => 'March',
        4 => 'April',
        5 => 'May',
        6 => 'June',
        7 => 'July',
        8 => 'August',
        9 => 'September',
        10 => 'October',
        11 => 'November',
        12 => 'December',
    ];

    public function __construct(private readonly TargetDimensionCatalog $dimensionCatalog) {}

    /**
     * @param  array<int, array{month:int,user_id:int|null,split_id:int,value:int|float|string}>  $changes
     */
    public function handle(int $dealerId, int $year, TargetMetric $metric, array $changes): int
    {
        $dimensions = $this->dimensionCatalog->for($metric, $dealerId);
        $validSplitIds = array_column($dimensions['splits'], 'id');
        $validUserIds = array_column($dimensions['users'], 'id');
        $normalized = $this->normalizeAndValidate($changes, $validSplitIds, $validUserIds);

        return DB::transaction(function () use (
            $dealerId,
            $year,
            $metric,
            $normalized,
            $validSplitIds,
            $validUserIds,
            $dimensions,
        ): int {
            $existing = Target::query()
                ->where('dealer_id', $dealerId)
                ->where('year', $year)
                ->where('field_id', $metric->value)
                ->lockForUpdate()
                ->get();
            $finalValues = [];

            foreach ($existing as $target) {
                $finalValues[$this->key(
                    (int) $target->month,
                    $target->user_id ? (int) $target->user_id : null,
                    (int) $target->split_id,
                )] = (float) $target->value;
            }

            foreach ($normalized as $change) {
                $finalValues[$this->key($change['month'], $change['user_id'], $change['split_id'])]
                    = (float) $change['value'];
            }

            $this->validateBreakdowns(
                $metric,
                $finalValues,
                $validSplitIds,
                $validUserIds,
                $dimensions['split_label'],
                $dimensions['user_label'],
            );

            foreach ($normalized as $change) {
                Target::query()->updateOrCreate([
                    'dealer_id' => $dealerId,
                    'year' => $year,
                    'month' => $change['month'],
                    'field_id' => $metric->value,
                    'user_id' => $change['user_id'],
                    'split_id' => $change['split_id'],
                ], [
                    'value' => $change['value'],
                ]);
            }

            return count($normalized);
        });
    }

    /**
     * @param  array<int, array{month:int,user_id:int|null,split_id:int,value:int|float|string}>  $changes
     * @param  array<int, int>  $validSplitIds
     * @param  array<int, int>  $validUserIds
     * @return array<int, array{month:int,user_id:int|null,split_id:int,value:string}>
     */
    private function normalizeAndValidate(array $changes, array $validSplitIds, array $validUserIds): array
    {
        $normalized = [];
        $seen = [];
        $errors = [];

        foreach ($changes as $index => $change) {
            $month = (int) $change['month'];
            $userId = ($change['user_id'] ?? null) ? (int) $change['user_id'] : null;
            $splitId = (int) $change['split_id'];
            $key = $this->key($month, $userId, $splitId);

            if (isset($seen[$key])) {
                $errors["targets.{$index}"] = 'This target cell appears more than once.';
            }

            if ($userId !== null && ! in_array($userId, $validUserIds, true)) {
                $errors["targets.{$index}.user_id"] = 'The selected user is not an active member of this target section.';
            }

            if ($splitId !== 0 && ! in_array($splitId, $validSplitIds, true)) {
                $errors["targets.{$index}.split_id"] = 'The selected target breakdown is not active for this dealer.';
            }

            $seen[$key] = true;
            $normalized[] = [
                'month' => $month,
                'user_id' => $userId,
                'split_id' => $splitId,
                'value' => number_format(round((float) $change['value'], 2), 2, '.', ''),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    /**
     * @param  array<string, float>  $values
     * @param  array<int, int>  $splitIds
     * @param  array<int, int>  $userIds
     */
    private function validateBreakdowns(
        TargetMetric $metric,
        array $values,
        array $splitIds,
        array $userIds,
        string $splitLabel,
        string $userLabel,
    ): void {
        if (! $metric->mustMatchBreakdowns()) {
            return;
        }

        $errors = [];
        $breakdownSplitIds = array_values(array_filter(
            $splitIds,
            fn (int $splitId): bool => collect(range(1, 12))->contains(
                fn (int $month): bool => $this->value($values, $month, null, $splitId) !== 0.0,
            ),
        ));

        foreach (range(1, 12) as $month) {
            $overall = $this->value($values, $month, null, 0);
            $splitValues = array_map(
                fn (int $splitId): float => $this->value($values, $month, null, $splitId),
                $splitIds,
            );
            $userValues = array_map(
                fn (int $userId): float => $this->value($values, $month, $userId, 0),
                $userIds,
            );

            if ($this->containsTarget($splitValues) && ! $this->matches($metric, array_sum($splitValues), $overall)) {
                $errors[] = self::MONTH_NAMES[$month].": {$splitLabel} total does not match the monthly target.";
            }

            if ($this->containsTarget($userValues) && ! $this->matches($metric, array_sum($userValues), $overall)) {
                $errors[] = self::MONTH_NAMES[$month].": {$userLabel} total does not match the monthly target.";
            }

            if (count($breakdownSplitIds) < 2) {
                continue;
            }

            foreach ($userIds as $userId) {
                $breakdownValues = array_map(
                    fn (int $splitId): float => $this->value($values, $month, $userId, $splitId),
                    $breakdownSplitIds,
                );

                if ($this->containsTarget($breakdownValues)
                    && ! $this->matches(
                        $metric,
                        array_sum($breakdownValues),
                        $this->value($values, $month, $userId, 0),
                    )) {
                    $errors[] = self::MONTH_NAMES[$month].": {$userLabel} breakdown does not match its target.";
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'targets' => implode(' ', array_slice(array_unique($errors), 0, 8)),
            ]);
        }
    }

    /** @param array<int, float> $values */
    private function containsTarget(array $values): bool
    {
        return collect($values)->contains(fn (float $value): bool => abs($value) > 0.00001);
    }

    private function matches(TargetMetric $metric, float $first, float $second): bool
    {
        $precision = $metric->unit() === 'units' ? 0 : 2;

        return round($first, $precision) === round($second, $precision);
    }

    /** @param array<string, float> $values */
    private function value(array $values, int $month, ?int $userId, int $splitId): float
    {
        return $values[$this->key($month, $userId, $splitId)] ?? 0.0;
    }

    private function key(int $month, ?int $userId, int $splitId): string
    {
        return "{$month}|".($userId ?? 0)."|{$splitId}";
    }
}
