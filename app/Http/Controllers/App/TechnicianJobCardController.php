<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\JobCards\WorkshopHealthChecks;
use App\Http\Requests\JobCards\UpdateTechnicianJobCardRequest;
use App\JobCards\JobCardActivityLogger;
use App\JobCards\JobCardAuditSnapshot;
use App\JobCards\JobCardData;
use App\JobCards\JobCardDocumentData;
use App\JobCards\TechnicianJobCardAccess;
use App\JobCards\TechnicianTimerManager;
use App\Models\JobCard;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class TechnicianJobCardController extends Controller
{
    public function index(TechnicianJobCardAccess $access): Response
    {
        $technician = $this->technician();
        $jobCards = $access->query($technician)
            ->with(['extra', 'scheduleEntries' => fn ($query) => $query
                ->where('status', 'active')
                ->where('user_id', $technician->getKey())
                ->orderBy('start')])
            ->orderByDesc('date')
            ->get()
            ->map(fn (JobCard $jobCard): array => [
                'id' => (int) $jobCard->getKey(),
                'number' => (int) $jobCard->number,
                'status' => $jobCard->status,
                'date' => $jobCard->date?->toIso8601String(),
                'registration' => $jobCard->registration,
                'vehicle' => trim(implode(' ', array_filter([
                    $jobCard->vehicle_make,
                    $jobCard->vehicle_model,
                    $jobCard->vehicle_trim,
                ]))),
                'instructions' => JobCardData::plainText($jobCard->extra?->instructions),
                'next_appointment' => $jobCard->scheduleEntries->first()?->start?->toIso8601String(),
                'url' => route('app.technician.job-cards.show', $jobCard),
            ]);

        return Inertia::render('App/Technician/JobCards/Index', [
            'job_cards' => $jobCards,
        ]);
    }

    public function show(
        int $jobCard,
        TechnicianJobCardAccess $access,
        TechnicianTimerManager $timers,
    ): Response {
        $technician = $this->technician();
        $jobCard = $this->findAssigned($access, $technician, $jobCard);

        return Inertia::render('App/Technician/JobCards/Show', [
            'job_card' => [
                ...JobCardData::forShow($jobCard),
                'work_carried_out' => $jobCard->carriedOutNotes->pluck('description')->values(),
                'work_outstanding' => $jobCard->outstandingNotes->pluck('description')->filter()->values(),
                'documents' => JobCardDocumentData::collection($jobCard),
            ],
            'actions' => [
                'health_check_url' => $jobCard->dealer->health_check_enabled && app(WorkshopHealthChecks::class)->assigned($jobCard)->exists()
                    ? route('app.job-cards.health-check.show', $jobCard) : null,
                'update_url' => route('app.technician.job-cards.update', $jobCard),
                'timer_url' => route('app.technician.job-cards.timer', $jobCard),
                'document_upload_url' => route('app.job-cards.documents.store', $jobCard),
            ],
            'timer' => $timers->state($jobCard, $technician),
        ]);
    }

    public function update(
        UpdateTechnicianJobCardRequest $request,
        int $jobCard,
        TechnicianJobCardAccess $access,
        JobCardActivityLogger $activity,
        JobCardAuditSnapshot $auditSnapshot,
    ): RedirectResponse {
        $technician = $this->technician();
        $jobCard = $this->findAssigned($access, $technician, $jobCard);
        abort_if(strtolower(trim((string) $jobCard->status)) === 'closed', 403);
        $data = $request->validated();
        $before = $auditSnapshot->capture($jobCard);

        DB::transaction(function () use ($jobCard, $technician, $data, $before, $activity, $auditSnapshot): void {
            $details = Arr::map($data['vehicle_detail'], static function (mixed $value): mixed {
                $value = is_string($value) ? trim($value) : $value;

                return $value === '' ? null : $value;
            });
            $jobCard->vehicleDetail()->updateOrCreate(
                ['job_card_id' => $jobCard->getKey()],
                $details,
            );
            $jobCard->extra()->updateOrCreate(['id' => $jobCard->getKey()], [
                'odometer' => is_numeric($details['mileage'] ?? null) ? (int) $details['mileage'] : null,
                'odometer_type' => $details['odometer_type'] ?? null,
            ]);
            $jobCard->carriedOutNotes()->delete();
            $jobCard->carriedOutNotes()->createMany(collect($data['work_carried_out'])
                ->map(fn (string $note): array => ['description' => trim($note)])->all());
            $jobCard->outstandingNotes()->delete();
            $jobCard->outstandingNotes()->createMany(collect($data['work_outstanding'])
                ->map(fn (string $note): array => ['description' => trim($note)])->all());
            $jobCard->refresh();
            $activity->record(
                $jobCard,
                $technician,
                'technician_updated_workshop',
                'workshop',
                'Workshop details updated by technician',
                $activity->changes($before, $auditSnapshot->capture($jobCard)),
            );
        });

        return redirect()->route('app.technician.job-cards.show', $jobCard)
            ->with('status', 'Workshop details updated successfully.');
    }

    private function technician(): User
    {
        $user = request()->user();
        abort_unless($user?->operationalRole() === 'technician', 403);

        return $user;
    }

    private function findAssigned(TechnicianJobCardAccess $access, User $technician, int $id): JobCard
    {
        return $access->query($technician)
            ->with([
                'carriedOutNotes', 'contact', 'extra', 'jobCardFaults', 'outstandingNotes',
                'jobCardDocuments.createdBy',
                'jobCardLines' => fn ($query) => $query->orderBy('order')->orderBy('id'),
                'pipeline', 'scheduleEntries.user', 'vehicle', 'vehicleDetail', 'warrantyPartner', 'workCategory',
            ])
            ->findOrFail($id);
    }
}
