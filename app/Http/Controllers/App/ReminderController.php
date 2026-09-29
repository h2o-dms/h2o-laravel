<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reminders\ReminderWriteRequest;
use App\Mail\ReminderAssignedMail;
use App\Models\Contact;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Reminder;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\UserNotificationPublisher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ReminderController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Reminder::class);
        $user = $request->user();

        $reminders = Reminder::query()
            ->where('dealer_id', $user->dealer_id)
            ->where('status', '!=', 'deleted')
            ->where(function (Builder $query) use ($user): void {
                $query->where('created_by_user_id', $user->getKey())
                    ->orWhereHas('assignedUsers', fn (Builder $assigned) => $assigned->whereKey($user->getKey()));
            })
            ->with(['assignedUsers:id,name', 'createdByUser:id,name'])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByRaw('due_at IS NULL')
            ->orderBy('due_at')
            ->latest('id')
            ->get()
            ->map(fn (Reminder $reminder): array => $this->reminderData($reminder, $user));

        return Inertia::render('App/Reminders/Index', [
            'reminders' => $reminders,
            'users' => User::query()
                ->where('dealer_id', $user->dealer_id)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(
        ReminderWriteRequest $request,
        UserNotificationPublisher $notifications,
    ): RedirectResponse {
        Gate::authorize('create', Reminder::class);
        $attributes = $this->attributes($request);

        $reminder = DB::transaction(function () use ($request, $attributes): Reminder {
            $reminder = Reminder::query()->create([
                ...$attributes,
                'dealer_id' => $request->user()->dealer_id,
                'created_by_user_id' => $request->user()->getKey(),
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
            $reminder->assignedUsers()->sync($request->validated('user_ids'));

            return $reminder->load('assignedUsers');
        });

        $this->notifyAssignees($reminder, $request->user(), $notifications);

        return back()->with('status', 'Reminder created.');
    }

    public function update(
        ReminderWriteRequest $request,
        int $reminder,
        UserNotificationPublisher $notifications,
    ): RedirectResponse {
        $model = $this->findReminder($request, $reminder);
        Gate::authorize('update', $model);
        $previousUserIds = $model->assignedUsers()->pluck('users.id');

        DB::transaction(function () use ($request, $model): void {
            $model->update([
                ...$this->attributes($request),
                'email_sent_at' => null,
                'updated_at' => now('UTC'),
            ]);
            $model->assignedUsers()->sync($request->validated('user_ids'));
            $model->emailDeliveries()->delete();
        });

        $newUsers = $model->fresh('assignedUsers')->assignedUsers
            ->whereNotIn('id', $previousUserIds);
        foreach ($newUsers as $user) {
            if ($user->isNot($request->user())) {
                $notifications->publish(
                    $user,
                    'reminder.assigned',
                    'New reminder assigned',
                    $model->title,
                    route('app.reminders.index'),
                    ['reminder_id' => $model->getKey()],
                    'reminder-assigned:'.$model->getKey().':'.$user->getKey(),
                );
            }
        }

        return back()->with('status', 'Reminder updated.');
    }

    public function complete(Request $request, int $reminder, UserNotificationPublisher $notifications): RedirectResponse
    {
        $model = $this->findReminder($request, $reminder);
        Gate::authorize('complete', $model);

        $model->update([
            'status' => 'completed',
            'completed_at' => now('UTC'),
            'completed_by_user_id' => $request->user()->getKey(),
            'updated_at' => now('UTC'),
        ]);

        if ((int) $model->created_by_user_id !== (int) $request->user()->getKey()) {
            $notifications->publish(
                $model->createdByUser,
                'reminder.completed',
                'Reminder completed',
                $request->user()->name.' completed: '.$model->title,
                route('app.reminders.index'),
                ['reminder_id' => $model->getKey()],
                'reminder-completed:'.$model->getKey(),
            );
        }

        return back()->with('status', 'Reminder completed.');
    }

    public function archive(Request $request, int $reminder): RedirectResponse
    {
        $model = $this->findReminder($request, $reminder);
        Gate::authorize('archive', $model);
        $model->update(['status' => 'archived', 'updated_at' => now('UTC')]);

        return back()->with('status', 'Reminder archived.');
    }

    public function linkedMatches(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:vehicle,sale,jobcard,contact,lead'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $dealerId = $request->user()->dealer_id;

        $results = match ($validated['type']) {
            'vehicle' => Vehicle::query()->where('dealer_id', $dealerId)
                ->when($search, fn (Builder $q) => $q->where(fn (Builder $nested) => $nested
                    ->where('registration', 'like', "%{$search}%")
                    ->orWhere('make_name', 'like', "%{$search}%")
                    ->orWhere('model_name', 'like', "%{$search}%")))
                ->limit(20)->get()->map(fn (Vehicle $item) => ['id' => $item->id, 'label' => trim("{$item->registration} - {$item->make_name} {$item->model_name}")]),
            'sale' => Sale::query()->where('dealer_id', $dealerId)->with('vehicle:id,registration,make_name,model_name')
                ->when($search, fn (Builder $q) => $q->where(fn (Builder $nested) => $nested
                    ->where('customer_name', 'like', "%{$search}%")
                    ->orWhereHas('vehicle', fn (Builder $vehicle) => $vehicle->where('registration', 'like', "%{$search}%"))))
                ->latest('id')->limit(20)->get()->map(fn (Sale $item) => ['id' => $item->id, 'label' => 'Sale #'.$item->id.' - '.($item->vehicle?->registration ?: $item->customer_name)]),
            'jobcard' => JobCard::query()->where('dealer_id', $dealerId)
                ->when($search, fn (Builder $q) => $q->where(fn (Builder $nested) => $nested
                    ->where('number', 'like', "%{$search}%")
                    ->orWhere('registration', 'like', "%{$search}%")
                    ->orWhere('contact_name', 'like', "%{$search}%")))
                ->latest('id')->limit(20)->get()->map(fn (JobCard $item) => ['id' => $item->id, 'label' => 'Job card #'.$item->number.' - '.($item->registration ?: $item->contact_name)]),
            'contact' => Contact::query()->where('dealer_id', $dealerId)->where('status', '!=', 'deleted')
                ->when($search, fn (Builder $q) => $q->where(fn (Builder $nested) => $nested
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")))
                ->limit(20)->get()->map(fn (Contact $item) => ['id' => $item->id, 'label' => trim($item->name ?: "{$item->first_name} {$item->last_name}")]),
            'lead' => Lead::query()->where('dealer_id', $dealerId)->where('status', '!=', 'deleted')
                ->when($search, fn (Builder $q) => $q->where(fn (Builder $nested) => $nested
                    ->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")))
                ->latest('id')->limit(20)->get()->map(fn (Lead $item) => ['id' => $item->id, 'label' => trim("{$item->first_name} {$item->last_name}")]),
        };

        return response()->json(['data' => $results->values()]);
    }

    private function attributes(ReminderWriteRequest $request): array
    {
        $data = $request->validated();
        $this->assertLinkedObject($request, $data['linked_object_type'] ?? null, $data['linked_object_id'] ?? null);

        return [
            'title' => $data['title'],
            'notes' => $data['notes'] ?? null,
            'linked_object_type' => $data['linked_object_type'] ?? null,
            'linked_object_id' => $data['linked_object_id'] ?? null,
            'linked_object_label' => $data['linked_object_label'] ?? null,
            'due_at' => filled($data['due_at'] ?? null)
                ? CarbonImmutable::parse($data['due_at'], config('h2o.display_timezone'))->utc()
                : null,
            'email_notifications' => (bool) ($data['email_notifications'] ?? false),
        ];
    }

    private function assertLinkedObject(Request $request, ?string $type, ?int $id): void
    {
        if (! $type || ! $id) {
            return;
        }

        $model = match ($type) {
            'vehicle' => Vehicle::class,
            'sale' => Sale::class,
            'jobcard' => JobCard::class,
            'contact' => Contact::class,
            'lead' => Lead::class,
        };

        if (! $model::query()->whereKey($id)->where('dealer_id', $request->user()->dealer_id)->exists()) {
            throw ValidationException::withMessages(['linked_object_id' => 'The linked record is not available for this dealer.']);
        }
    }

    private function findReminder(Request $request, int $id): Reminder
    {
        return Reminder::query()->where('dealer_id', $request->user()->dealer_id)
            ->with(['assignedUsers', 'createdByUser'])->findOrFail($id);
    }

    private function notifyAssignees(Reminder $reminder, User $actor, UserNotificationPublisher $notifications): void
    {
        $reminder->loadMissing('dealer');

        foreach ($reminder->assignedUsers as $user) {
            if ($reminder->email_notifications && filled($user->email)) {
                Mail::to($user->email)->queue(new ReminderAssignedMail($reminder, $user));
            }

            if ($user->is($actor)) {
                continue;
            }
            $notifications->publish($user, 'reminder.assigned', 'New reminder assigned', $reminder->title,
                route('app.reminders.index'), ['reminder_id' => $reminder->getKey()],
                'reminder-assigned:'.$reminder->getKey().':'.$user->getKey());
        }
    }

    private function reminderData(Reminder $reminder, User $user): array
    {
        return [
            'id' => $reminder->getKey(),
            'title' => $reminder->title,
            'notes' => $reminder->notes,
            'status' => $reminder->status,
            'due_at' => $reminder->due_at?->toIso8601String(),
            'due_at_local' => $reminder->due_at?->clone()->timezone(config('h2o.display_timezone'))->format('Y-m-d\TH:i'),
            'email_notifications' => (bool) $reminder->email_notifications,
            'linked_object_type' => $reminder->linked_object_type,
            'linked_object_id' => $reminder->linked_object_id,
            'linked_object_label' => $reminder->linked_object_label,
            'creator' => ['id' => $reminder->createdByUser?->id, 'name' => $reminder->createdByUser?->name],
            'assigned_users' => $reminder->assignedUsers->map->only(['id', 'name'])->values(),
            'can_edit' => Gate::forUser($user)->allows('update', $reminder),
            'can_complete' => Gate::forUser($user)->allows('complete', $reminder),
            'can_archive' => Gate::forUser($user)->allows('archive', $reminder),
        ];
    }
}
