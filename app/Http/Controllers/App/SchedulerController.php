<?php

namespace App\Http\Controllers\App;

use App\Automations\AutomationRunner;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scheduler\SaveScheduleEntryRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\Sendmode;
use App\JobCards\JobCardActivityLogger;
use App\Models\JobCard;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Scheduler\SaveScheduleEntry;
use App\Tenancy\DealerContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class SchedulerController extends Controller
{
    public function index(Request $request, DealerContext $dealerContext): Response
    {
        Gate::authorize('viewAny', ScheduleEntry::class);
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', 'in:day,week,month'],
        ]);
        $timezone = config('h2o.display_timezone');
        $date = isset($validated['date'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['date'], $timezone)->startOfDay()
            : CarbonImmutable::now($timezone)->startOfDay();
        $view = $validated['view'] ?? 'day';
        [$rangeStart, $rangeEnd] = match ($view) {
            'week' => [$date->startOfWeek(), $date->endOfWeek()],
            'month' => [$date->startOfMonth(), $date->endOfMonth()],
            default => [$date, $date->endOfDay()],
        };
        $dealerId = $dealerContext->id();
        $technicians = $this->technicians($dealerId);
        $events = ScheduleEntry::query()->forDealer($dealerId)
            ->whereIn('status', ['active', 'complete'])
            ->whereHas('jobCard', fn ($query) => $query->where('dealer_id', $dealerId)->where('archived', false))
            ->whereBetween('start', [$rangeStart->utc(), $rangeEnd->utc()])
            ->whereIn('user_id', $technicians->pluck('id'))
            ->with([
                'user:id,name,colour,border',
                'jobCard:id,dealer_id,number,status,registration,contact_name,vehicle_make,vehicle_model,vehicle_trim',
                'jobCard.extra:id,instructions,job_description',
                'jobCard.jobCardFaults:id,job_card_id,description',
            ])->orderBy('start')->orderBy('id')->get()
            ->map(fn (ScheduleEntry $entry): array => $this->eventData($entry, $timezone));

        $promptId = $request->session()->pull('booking_email_schedule_id');
        $prompt = $promptId ? ScheduleEntry::query()->forDealer($dealerId)->where('status', 'active')->find($promptId) : null;

        return Inertia::render('App/Scheduler/Index', [
            'booking_email_prompt' => $prompt && Gate::allows('update', $prompt) ? [
                'url' => route('app.scheduler.booking-email', $prompt),
                'channels' => $request->session()->pull('booking_message_channels', []),
            ] : null,
            'date' => $date->toDateString(),
            'view' => $view,
            'range' => [
                'start' => $rangeStart->toDateString(),
                'end' => $rangeEnd->toDateString(),
                'label' => $this->rangeLabel($view, $rangeStart, $rangeEnd),
            ],
            'technicians' => $technicians->map(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'colour' => $user->colour ?: '#0f766e',
                'border' => $user->border ?: '#115e59',
            ])->values(),
            'events' => $events->values(),
            'can_manage' => Gate::allows('create', ScheduleEntry::class),
            'actions' => [
                'store_url' => route('app.scheduler.store'),
                'job_matches_url' => route('app.scheduler.job-matches'),
            ],
        ]);
    }

    public function jobMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', ScheduleEntry::class);
        $search = trim((string) $request->query('search'));

        if (mb_strlen($search) < 2) {
            return response()->json(['job_cards' => []]);
        }

        $jobs = JobCard::query()->forCurrentDealer()->where('archived', false)
            ->whereIn('status', ['active', 'awaiting approval'])
            ->withSum(['jobCardLines as labour_hours' => fn ($lines) => $lines
                ->where('item_type', 'cost')->whereIn('item_id', DB::table('costs')
                    ->where('dealer_id', $request->user()->dealer_id)->where('category_key', 'service_aftersales')->select('id'))], 'qty')
            ->withSum(['scheduleEntries as booked_minutes' => fn ($entries) => $entries
                ->where('dealer_id', $request->user()->dealer_id)->whereIn('status', ['active', 'complete'])], 'length')
            ->where(function (Builder $query) use ($search): void {
                $query->where('number', 'like', "%{$search}%")
                    ->orWhere('registration', 'like', "%{$search}%")
                    ->orWhere('contact_name', 'like', "%{$search}%")
                    ->orWhere('vehicle_make', 'like', "%{$search}%")
                    ->orWhere('vehicle_model', 'like', "%{$search}%");
            })->orderByDesc('date')->limit(15)->get()
            ->map(fn (JobCard $job): array => [
                'id' => (int) $job->getKey(),
                'number' => (int) $job->number,
                'status' => $job->status,
                'registration' => $job->registration,
                'contact' => $job->contact_name,
                'vehicle' => trim("{$job->vehicle_make} {$job->vehicle_model} {$job->vehicle_trim}"),
                'suggested_minutes' => $this->suggestedMinutes((float) $job->labour_hours, (int) $job->booked_minutes),
            ]);

        return response()->json(['job_cards' => $jobs]);
    }

    public function store(
        SaveScheduleEntryRequest $request,
        SaveScheduleEntry $save,
        AutomationRunner $automations,
        Sendmode $sms,
        DealerIntegrationSettings $settings,
    ): RedirectResponse {
        Gate::authorize('create', ScheduleEntry::class);
        $entry = $save->handle($request->validated(), $request->user());
        if ($entry->status === 'active' && $entry->firstBooking && ($channels = $automations->bookingChannels($entry, $sms, $settings))) {
            $request->session()->flash('booking_email_schedule_id', $entry->id);
            $request->session()->flash('booking_message_channels', $channels);
        }

        return back()->with('status', "Appointment #{$entry->getKey()} created.");
    }

    private function suggestedMinutes(float $labourHours, int $booked): int
    {
        $remaining = (int) round($labourHours * 60) - $booked;

        return $remaining > 0 ? min(480, max(5, $remaining)) : 60;
    }

    public function bookingEmail(Request $request, int $scheduleEntry, AutomationRunner $automations): RedirectResponse
    {
        $entry = ScheduleEntry::query()->forCurrentDealer()->where('status', 'active')->findOrFail($scheduleEntry);
        Gate::authorize('update', $entry);
        $channel = $request->validate(['channel' => ['nullable', 'in:email,sms']])['channel'] ?? 'email';
        $results = $automations->scheduleSaved($entry, $request->user(), 'schedule.created', channel: $channel);
        $failed = collect($results)->contains(fn ($result) => ($result['status'] ?? null) === 'failed');

        return back()->with($failed ? 'error' : 'status', $failed ? 'Booking saved, but its messages could not be scheduled. Check the automation history.' : 'Booking messages processed. Check the automation history for delivery.');
    }

    public function update(
        SaveScheduleEntryRequest $request,
        int $scheduleEntry,
        SaveScheduleEntry $save,
        AutomationRunner $automations,
    ): RedirectResponse {
        $entry = ScheduleEntry::query()->forCurrentDealer()->findOrFail($scheduleEntry);
        Gate::authorize('update', $entry);
        $entry = $save->handle($request->validated(), $request->user(), $entry);
        $automations->scheduleSaved($entry, $request->user(), scheduledOnly: true);

        return back()->with('status', 'Appointment updated.');
    }

    public function destroy(
        int $scheduleEntry,
        AutomationRunner $automations,
        JobCardActivityLogger $activity,
    ): RedirectResponse {
        $entry = ScheduleEntry::query()->forCurrentDealer()->with('jobCard')->findOrFail($scheduleEntry);
        Gate::authorize('delete', $entry);
        $beforeStatus = ucfirst((string) $entry->status);
        $jobCard = $entry->jobCard;
        $entry->update(['status' => 'deleted']);
        $automations->cancelPendingForSchedule($entry);
        if ($jobCard) {
            $activity->record(
                $jobCard,
                request()->user(),
                'appointment_archived',
                'scheduler',
                'Technician appointment archived',
                [['field' => 'Appointment status', 'before' => $beforeStatus, 'after' => 'Archived']],
                ['schedule_entry_id' => $entry->getKey()],
            );
        }

        return back()->with('status', 'Appointment archived.');
    }

    private function technicians(int $dealerId)
    {
        return User::query()->forDealer($dealerId)->where('status', 'active')
            ->where(function (Builder $query): void {
                $query->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = ?", ['technician'])
                    ->orWhereRaw("LOWER(TRIM(COALESCE(permissions, ''))) = ?", ['technician']);
            })->orderBy('display_order')->orderBy('name')->get();
    }

    private function eventData(ScheduleEntry $entry, string $timezone): array
    {
        $start = $entry->start?->clone()->setTimezone($timezone);
        $job = $entry->jobCard;
        $vehicle = trim(implode(' ', array_filter([
            $job?->vehicle_make,
            $job?->vehicle_model,
            $job?->vehicle_trim,
        ])));

        return [
            'id' => (int) $entry->getKey(),
            'technician_id' => (int) $entry->user_id,
            'job_card_id' => (int) $entry->job_id,
            'start' => $start?->format('Y-m-d\TH:i'),
            'date' => $start?->toDateString(),
            'start_time' => $start?->format('H:i'),
            'end_time' => $start?->addMinutes((int) $entry->length)->format('H:i'),
            'length' => (int) $entry->length,
            'status' => $entry->status,
            'details' => $entry->details,
            'job' => [
                'number' => (int) $job?->number,
                'status' => $job?->status,
                'registration' => $job?->registration,
                'contact' => $job?->contact_name,
                'vehicle' => $vehicle,
                'instructions' => $job?->extra?->instructions,
                'description' => $job?->extra?->job_description,
                'faults' => $job?->jobCardFaults->pluck('description')->values()->all() ?? [],
                'url' => $job ? route('app.job-cards.show', $job) : null,
            ],
            'update_url' => route('app.scheduler.update', $entry),
            'delete_url' => route('app.scheduler.destroy', $entry),
        ];
    }

    private function rangeLabel(string $view, CarbonImmutable $start, CarbonImmutable $end): string
    {
        return match ($view) {
            'week' => $start->format('j M').' - '.$end->format('j M Y'),
            'month' => $start->format('F Y'),
            default => $start->format('l j F Y'),
        };
    }
}
