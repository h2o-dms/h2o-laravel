<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\JobCard;
use App\Models\JobCardPipeline;
use App\Models\JobCardWorkCategory;
use App\Models\User;
use App\Tenancy\DealerContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class JobCardController extends Controller
{
    public function index(Request $request, DealerContext $dealerContext): Response
    {
        Gate::authorize('viewAny', JobCard::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'job_status' => ['nullable', 'in:active,awaiting_approval,closed'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ]);

        $dealerId = $dealerContext->id();
        $search = trim((string) ($validated['search'] ?? ''));
        $jobStatus = $validated['job_status'] ?? null;
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;
        $perPage = (int) ($validated['per_page'] ?? 25);

        $pipelines = JobCardPipeline::query()
            ->select(['id', 'name'])
            ->where('dealer_id', $dealerId)
            ->where('status', '!=', 'deleted')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $workCategories = JobCardWorkCategory::query()
            ->select(['id', 'name'])
            ->where('status', '!=', 'deleted')
            ->where('legacy_dealer_id', '=', 0)
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $technicians = User::query()
            ->select(['id', 'name'])
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->where(function (Builder $query): void {
                $query->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = ?", ['technician'])
                    ->orWhere(function (Builder $query): void {
                        $query->whereRaw("TRIM(COALESCE(type, '')) = ''")
                            ->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) = ?", ['technician']);
                    });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $positiveInteger = static function (mixed $value): ?int {
            $integer = filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);

            return $integer === false ? null : $integer;
        };

        $requestedPipelineId = $positiveInteger($request->query('pipeline_id'));
        $requestedWorkCategoryId = $positiveInteger($request->query('work_category_id'));
        $requestedTechnicianId = $positiveInteger($request->query('technician_id'));

        $pipelineId = $requestedPipelineId !== null && $pipelines->contains('id', $requestedPipelineId)
            ? $requestedPipelineId
            : null;
        $workCategoryId = $requestedWorkCategoryId !== null && $workCategories->contains('id', $requestedWorkCategoryId)
            ? $requestedWorkCategoryId
            : null;
        $technicianId = $requestedTechnicianId !== null && $technicians->contains('id', $requestedTechnicianId)
            ? $requestedTechnicianId
            : null;
        $technicianIds = $technicians->pluck('id');

        $jobCards = JobCard::query()
            ->select([
                'id',
                'dealer_id',
                'contact_id',
                'vehicle_id',
                'job_card_pipeline_id',
                'job_card_work_category_id',
                'number',
                'status',
                'date',
                'contact_name',
                'registration',
                'vehicle_make',
                'vehicle_model',
                'vehicle_trim',
                'vehicle_vin',
            ])
            ->where('dealer_id', $dealerId)
            ->where('status', '!=', 'deleted')
            ->with([
                'pipeline' => fn ($query) => $query
                    ->select(['id', 'dealer_id', 'name'])
                    ->where('dealer_id', $dealerId)
                    ->where('status', '!=', 'deleted'),
                'workCategory' => fn ($query) => $query
                    ->select(['id', 'name'])
                    ->where('status', '!=', 'deleted'),
                'contact' => fn ($query) => $query
                    ->select(['id', 'dealer_id', 'name'])
                    ->where('dealer_id', $dealerId)
                    ->where('status', '!=', 'deleted'),
                'vehicle' => fn ($query) => $query
                    ->select(['id', 'dealer_id', 'registration', 'make_name', 'model_name', 'trim'])
                    ->where('dealer_id', $dealerId)
                    ->where('status', '!=', 'deleted'),
                'scheduleEntries' => fn ($query) => $query
                    ->select(['id', 'dealer_id', 'job_id', 'user_id'])
                    ->where('dealer_id', $dealerId)
                    ->where('status', '!=', 'deleted')
                    ->whereIn('user_id', $technicianIds)
                    ->with(['user' => fn ($query) => $query
                        ->select(['id', 'dealer_id', 'name'])
                        ->where('dealer_id', $dealerId)
                        ->where('status', 'active')
                        ->whereIn('id', $technicianIds)]),
            ])
            ->when($search !== '', function (Builder $query) use ($search, $dealerId): void {
                $term = "%{$search}%";

                $query->where(function (Builder $query) use ($term, $dealerId): void {
                    $query->where('contact_name', 'like', $term)
                        ->orWhere('registration', 'like', $term)
                        ->orWhere('number', 'like', $term)
                        ->orWhere('vehicle_make', 'like', $term)
                        ->orWhere('vehicle_model', 'like', $term)
                        ->orWhere('vehicle_trim', 'like', $term)
                        ->orWhere('vehicle_vin', 'like', $term)
                        ->orWhere('status', 'like', $term)
                        ->orWhereHas('contact', fn (Builder $query) => $query
                            ->where('dealer_id', $dealerId)
                            ->where('status', '!=', 'deleted')
                            ->where('name', 'like', $term))
                        ->orWhereHas('vehicle', fn (Builder $query) => $query
                            ->where('dealer_id', $dealerId)
                            ->where('status', '!=', 'deleted')
                            ->where(function (Builder $query) use ($term): void {
                                $query->where('registration', 'like', $term)
                                    ->orWhere('make_name', 'like', $term)
                                    ->orWhere('model_name', 'like', $term)
                                    ->orWhere('trim', 'like', $term);
                            }));
                });
            })
            ->when($jobStatus === 'active', fn (Builder $query) => $query
                ->whereIn('status', ['active', 'back order']))
            ->when($jobStatus === 'awaiting_approval', fn (Builder $query) => $query
                ->where('status', 'awaiting approval'))
            ->when($jobStatus === 'closed', fn (Builder $query) => $query
                ->where('status', 'closed'))
            ->when($pipelineId !== null, fn (Builder $query) => $query
                ->where('job_card_pipeline_id', $pipelineId))
            ->when($workCategoryId !== null, fn (Builder $query) => $query
                ->where('job_card_work_category_id', $workCategoryId))
            ->when($technicianId !== null, fn (Builder $query) => $query
                ->whereHas('scheduleEntries', fn (Builder $query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', '!=', 'deleted')
                    ->where('user_id', $technicianId)
                    ->whereHas('user', fn (Builder $query) => $query
                        ->where('dealer_id', $dealerId)
                        ->where('status', 'active')
                        ->where('id', $technicianId))))
            ->when($dateFrom !== null, fn (Builder $query) => $query
                ->where('date', '>=', "{$dateFrom} 00:00:00"))
            ->when($dateTo !== null, fn (Builder $query) => $query
                ->where('date', '<=', "{$dateTo} 23:59:59"))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (JobCard $jobCard): array {
                $status = match (strtolower(trim((string) $jobCard->status))) {
                    'active', 'back order' => 'Active',
                    'awaiting approval' => 'Awaiting approval',
                    'closed' => 'Closed',
                    default => 'Unknown',
                };
                $vehicleParts = array_values(array_filter([
                    trim((string) ($jobCard->vehicle_make ?: $jobCard->vehicle?->make_name)),
                    trim((string) ($jobCard->vehicle_model ?: $jobCard->vehicle?->model_name)),
                    trim((string) ($jobCard->vehicle_trim ?: $jobCard->vehicle?->trim)),
                ], static fn (string $part): bool => $part !== ''));

                return [
                    'id' => (int) $jobCard->getKey(),
                    'number' => $jobCard->number === null ? null : (int) $jobCard->number,
                    'status' => $status,
                    'date' => $jobCard->date?->toDateString(),
                    'pipeline' => $jobCard->pipeline?->name,
                    'work_category' => $jobCard->workCategory?->name,
                    'contact' => $jobCard->contact?->name ?: ($jobCard->contact_name ?: null),
                    'registration' => $jobCard->registration ?: $jobCard->vehicle?->registration,
                    'vehicle' => $vehicleParts === [] ? null : implode(' ', $vehicleParts),
                    'technicians' => $jobCard->scheduleEntries
                        ->pluck('user.name')
                        ->filter()
                        ->unique()
                        ->sort()
                        ->values()
                        ->all(),
                ];
            });

        return Inertia::render('App/JobCards/Index', [
            'job_cards' => $jobCards,
            'filters' => [
                'search' => $search,
                'job_status' => $jobStatus,
                'pipeline_id' => $pipelineId,
                'work_category_id' => $workCategoryId,
                'technician_id' => $technicianId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'per_page' => $perPage,
            ],
            'filter_options' => [
                'job_statuses' => [
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'awaiting_approval', 'label' => 'Awaiting approval'],
                    ['value' => 'closed', 'label' => 'Closed'],
                ],
                'pipelines' => $pipelines->map(fn (JobCardPipeline $pipeline): array => [
                    'id' => (int) $pipeline->getKey(),
                    'name' => $pipeline->name,
                ])->values(),
                'work_categories' => $workCategories->map(fn (JobCardWorkCategory $category): array => [
                    'id' => (int) $category->getKey(),
                    'name' => $category->name,
                ])->values(),
                'technicians' => $technicians->map(fn (User $technician): array => [
                    'id' => (int) $technician->getKey(),
                    'name' => $technician->name,
                ])->values(),
            ],
        ]);
    }
}
