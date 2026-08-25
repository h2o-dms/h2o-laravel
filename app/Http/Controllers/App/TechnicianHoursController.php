<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\SaveTechnicianHoursRequest;
use App\Models\TargetHour;
use App\Models\User;
use App\Users\DealerUserRole;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class TechnicianHoursController extends Controller
{
    private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    private const TYPES = ['available', 'unavailable', 'holiday'];

    public function show(Request $request, int $user): JsonResponse
    {
        $technician = $this->technician($user);
        Gate::authorize('view', $technician);
        $validated = $request->validate([
            'week_start' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $week = $this->week($validated['week_start'] ?? null);

        return response()->json($this->payload($technician, $week));
    }

    public function update(SaveTechnicianHoursRequest $request, int $user): JsonResponse
    {
        $technician = $this->technician($user);
        Gate::authorize('update', $technician);
        $data = $request->validated();
        $week = $this->week($data['week_start']);

        DB::transaction(function () use ($technician, $week, $data): void {
            $this->replaceWeek($technician, $week, $data['hours'], replaceAllTypes: true);

            if ($data['carry_over']) {
                $nextWeek = $week->addWeek();
                $yearEnd = $week->endOfYear();

                while ($nextWeek->lessThanOrEqualTo($yearEnd)) {
                    $this->replaceWeek($technician, $nextWeek, $data['hours'], replaceAllTypes: false);
                    $nextWeek = $nextWeek->addWeek();
                }
            }
        });

        return response()->json([
            ...$this->payload($technician, $week),
            'message' => 'Technician hours updated successfully.',
        ]);
    }

    private function technician(int $id): User
    {
        return User::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->where('type', DealerUserRole::Technician->value)
            ->findOrFail($id);
    }

    private function week(mixed $value): CarbonImmutable
    {
        $timezone = config('h2o.display_timezone');
        $date = filled($value)
            ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $value, $timezone)
            : CarbonImmutable::now($timezone);

        abort_if($date === false, 422, 'Invalid week start.');

        return $date->startOfWeek();
    }

    /** @return array<string, mixed> */
    private function payload(User $technician, CarbonImmutable $week): array
    {
        $timezone = config('h2o.display_timezone');
        $records = TargetHour::query()
            ->where('dealer_id', $technician->dealer_id)
            ->where('user_id', $technician->getKey())
            ->where('start', '>=', $week->utc())
            ->where('start', '<', $week->addWeek()->utc())
            ->get();
        $hours = collect(self::DAYS)->mapWithKeys(fn (string $day): array => [
            $day => array_fill_keys(self::TYPES, 0),
        ])->all();

        foreach ($records as $record) {
            $start = $record->start->clone()->setTimezone($timezone);
            $day = strtolower($start->format('D'));
            $type = strtolower(trim((string) ($record->type ?: $record->description)));

            if (isset($hours[$day][$type])) {
                $hours[$day][$type] += round($record->start->diffInMinutes($record->end) / 60, 2);
            }
        }

        return [
            'week_start' => $week->toDateString(),
            'week_end' => $week->addDays(6)->toDateString(),
            'hours' => $hours,
        ];
    }

    /** @param array<string, array<string, float|int|string>> $hours */
    private function replaceWeek(User $technician, CarbonImmutable $week, array $hours, bool $replaceAllTypes): void
    {
        $types = $replaceAllTypes ? self::TYPES : ['available'];
        TargetHour::query()
            ->where('dealer_id', $technician->dealer_id)
            ->where('user_id', $technician->getKey())
            ->where('start', '>=', $week->utc())
            ->where('start', '<', $week->addWeek()->utc())
            ->where(function ($query) use ($types): void {
                $query->whereIn(DB::raw('LOWER(type)'), $types)
                    ->orWhereIn(DB::raw('LOWER(description)'), $types);
            })
            ->delete();

        $colours = ['available' => '#198754', 'unavailable' => '#dc3545', 'holiday' => '#0d6efd'];

        foreach (self::DAYS as $dayIndex => $day) {
            foreach ($types as $type) {
                $duration = (float) ($hours[$day][$type] ?? 0);
                if ($duration <= 0) {
                    continue;
                }

                $start = $week->addDays($dayIndex)->startOfDay();
                TargetHour::query()->create([
                    'user_id' => $technician->getKey(),
                    'dealer_id' => $technician->dealer_id,
                    'description' => ucfirst($type),
                    'start' => $start->utc(),
                    'end' => $start->addMinutes((int) round($duration * 60))->utc(),
                    'color' => $colours[$type],
                    'group_id' => "technician-hours-{$technician->getKey()}-{$start->toDateString()}-{$type}",
                    'type' => ucfirst($type),
                    'notes' => null,
                ]);
            }
        }
    }
}
