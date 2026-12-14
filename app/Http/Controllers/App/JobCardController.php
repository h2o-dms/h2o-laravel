<?php

namespace App\Http\Controllers\App;

use App\CustomFields\DealerCustomFieldManager;
use App\Exports\ListingExcel;
use App\Http\Controllers\Controller;
use App\JobCards\WorkshopHealthChecks;
use App\Http\Requests\JobCards\CloseJobCardRequest;
use App\Http\Requests\JobCards\CreateJobCardCreditNoteRequest;
use App\Http\Requests\JobCards\SaveJobCardRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\WorkflowXeroExport;
use App\JobCards\CloseJobCard;
use App\JobCards\JobCardActivityData;
use App\JobCards\JobCardActivityLogger;
use App\JobCards\JobCardData;
use App\JobCards\JobCardDocumentData;
use App\JobCards\JobCardLifecycle;
use App\JobCards\JobCardWip;
use App\JobCards\PostJobCardCreditNote;
use App\JobCards\SaveJobCard;
use App\JobCards\TechnicianTimerManager;
use App\ListViews\ListSorting;
use App\ListViews\ListViewManager;
use App\ListViews\SortValue;
use App\Mail\DealerMailSender;
use App\Mail\EmailMessage;
use App\Mail\JobCardEstimateMail;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardPipeline;
use App\Models\JobCardTemplate;
use App\Models\JobCardWorkCategory;
use App\Models\Link;
use App\Models\Part;
use App\Models\PaymentPartner;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\UserNotificationPublisher;
use App\Sales\VehicleSaleStatus;
use App\Tenancy\DealerContext;
use App\VatRates\VatRateType;
use App\Vehicles\VehicleStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class JobCardController extends Controller
{
    public function create(Request $request, DealerContext $dealerContext): Response
    {
        Gate::authorize('create', JobCard::class);

        $validated = $request->validate(['vehicle_id' => ['nullable', 'integer', 'min:1']]);
        $vehicle = isset($validated['vehicle_id'])
            ? Vehicle::query()->forDealer($dealerContext->id())->with('extra')
                ->where('status', '!=', 'deleted')->findOrFail($validated['vehicle_id'])
            : null;
        if ($vehicle) {
            Gate::authorize('view', $vehicle);
        }

        return $this->formResponse(null, $dealerContext->id(), $vehicle);
    }

    public function store(SaveJobCardRequest $request, SaveJobCard $save): RedirectResponse
    {
        Gate::authorize('create', JobCard::class);
        $jobCard = $save->handle($request->validated(), $request->user());

        return redirect()->route('app.job-cards.show', $jobCard)
            ->with('status', "Job card #{$jobCard->number} created.");
    }

    public function show(int $jobCard): Response
    {
        $jobCard = $this->findJobCard($jobCard, true);
        Gate::authorize('view', $jobCard);
        $jobCard->load('jobCardDocuments.createdBy');
        $closingWorkCategories = $jobCard->dealer->closed_pipeline_enabled
            ? JobCardWorkCategory::query()->closedPipelines()
            : JobCardWorkCategory::query()->availableToDealer((int) $jobCard->dealer_id)->where('status', 'active');

        return Inertia::render('App/JobCards/Show', [
            'job_card' => [
                ...JobCardData::forShow($jobCard),
                'documents' => JobCardDocumentData::collection($jobCard),
            ],
            'activity' => JobCardActivityData::forShow($jobCard),
            'closing_work_categories' => $closingWorkCategories->orderBy('name')->get(['id', 'name']),
            'closed_categories' => Dealer::query()->findOrFail($jobCard->dealer_id)->closed_pipeline_enabled ? JobCardWorkCategory::query()->where('dealer_id', $jobCard->dealer_id)->where('status', 'active')->where('job_status', 'closed')->orderBy('name')->get(['id', 'name', 'mandatory']) : [],
            'maintenance' => [
                'archived' => (bool) $jobCard->archived, 'can_archive' => Gate::allows('archive', $jobCard),
                'can_manage_time' => Gate::allows('manageTime', $jobCard), 'can_manage_templates' => request()->user()->hasOperationalPermission('service manager'),
                'technicians' => User::query()->where('dealer_id', $jobCard->dealer_id)->where('status', 'active')->get()->filter(fn ($user) => $user->operationalRole() === 'technician')->map(fn ($user) => ['id' => $user->id, 'name' => $user->name])->values(),
                'logs' => $jobCard->technicianTimeLogs()->whereHas('user', fn ($query) => $query->where('dealer_id', $jobCard->dealer_id))->with('user')->orderBy('start')->get()->map(fn ($log) => [
                    'id' => $log->id, 'user_id' => $log->user_id, 'technician' => $log->user?->name,
                    'start' => $log->start?->clone()->setTimezone(config('h2o.display_timezone'))->format('Y-m-d\TH:i'),
                    'end' => $log->end?->clone()->setTimezone(config('h2o.display_timezone'))->format('Y-m-d\TH:i'),
                    'hours' => $log->end && $log->start ? max(0, $log->start->diffInSeconds($log->end) / 3600) : 0,
                ]),
            ],
            'actions' => [
                'health_check_url' => $jobCard->dealer->health_check_enabled ? route('app.job-cards.health-check.show', $jobCard) : null,
                'edit_url' => Gate::allows('update', $jobCard)
                    ? route('app.job-cards.edit', $jobCard)
                    : null,
                'send_to_technician_url' => Gate::allows('update', $jobCard)
                    ? route('app.job-cards.send-to-technician', $jobCard)
                    : null,
                'print_url' => route('app.job-cards.print', $jobCard),
                'print_estimate_url' => route('app.job-cards.print-estimate', $jobCard),
                'email_estimate_url' => Gate::allows('update', $jobCard)
                    ? route('app.job-cards.email-estimate', $jobCard)
                    : null,
                'document_upload_url' => Gate::allows('update', $jobCard)
                    ? route('app.job-cards.documents.store', $jobCard)
                    : null,
                'submit_for_approval_url' => Gate::allows('submitForApproval', $jobCard)
                    ? route('app.job-cards.submit-for-approval', $jobCard)
                    : null,
                'return_to_active_url' => Gate::allows('approve', $jobCard)
                    ? route('app.job-cards.return-to-active', $jobCard)
                    : null,
                'close_url' => Gate::allows('approve', $jobCard)
                    ? route('app.job-cards.close', $jobCard)
                    : null,
                'invoice_url' => $jobCard->financial_document_id
                    ? route('app.financial-documents.show', $jobCard->financial_document_id)
                    : null,
                'credit_note_url' => Gate::allows('createCreditNote', $jobCard)
                    ? route('app.job-cards.credit-notes.store', $jobCard)
                    : null,
            ],
        ]);
    }

    public function submitForApproval(
        int $jobCard,
        JobCardLifecycle $lifecycle,
        UserNotificationPublisher $notifications,
    ): RedirectResponse {
        $jobCard = $this->findJobCard($jobCard);
        Gate::authorize('submitForApproval', $jobCard);
        $jobCard = $lifecycle->submitForApproval($jobCard, request()->user());

        User::query()
            ->where('dealer_id', $jobCard->dealer_id)
            ->where('status', 'active')
            ->where(function (Builder $query): void {
                $roles = ['service manager', 'administrator', 'super admin'];
                $placeholders = implode(', ', array_fill(0, count($roles), '?'));
                $query->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) IN ({$placeholders})", $roles)
                    ->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) IN ({$placeholders})", $roles);
            })
            ->get()
            ->each(fn (User $manager) => $notifications->publish(
                $manager,
                'job_card_approval_requested',
                "Job card #{$jobCard->number} needs approval",
                trim("{$jobCard->registration} {$jobCard->vehicle_make} {$jobCard->vehicle_model}"),
                route('app.job-cards.show', $jobCard),
                ['job_card_id' => (int) $jobCard->getKey()],
                "job-card-approval:{$jobCard->getKey()}",
            ));

        return redirect()->route('app.job-cards.show', $jobCard)
            ->with('status', "Job card #{$jobCard->number} sent for approval.");
    }

    public function returnToActive(int $jobCard, JobCardLifecycle $lifecycle): RedirectResponse
    {
        $jobCard = $this->findJobCard($jobCard);
        Gate::authorize('approve', $jobCard);
        $jobCard = $lifecycle->returnToActive($jobCard, request()->user());

        return redirect()->route('app.job-cards.show', $jobCard)
            ->with('status', "Job card #{$jobCard->number} returned to active.");
    }

    public function close(
        CloseJobCardRequest $request,
        int $jobCard,
        CloseJobCard $close,
    ): RedirectResponse {
        $jobCard = $this->findJobCard($jobCard);
        Gate::authorize('approve', $jobCard);
        $jobCard = $close->handle($jobCard, $request->user(), $request->validated('document_date'), $request->validated('closed_work_category_id'), $request->validated('job_card_work_category_id'));

        $response = redirect()->route('app.job-cards.show', $jobCard)
            ->with('status', $jobCard->financial_document_id
                ? "Job card #{$jobCard->number} closed and invoiced."
                : "Job card #{$jobCard->number} closed.");

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $jobCard->financial_document_id);
    }

    public function creditNote(
        CreateJobCardCreditNoteRequest $request,
        int $jobCard,
        PostJobCardCreditNote $post,
    ): RedirectResponse {
        $jobCard = $this->findJobCard($jobCard);
        Gate::authorize('createCreditNote', $jobCard);
        $credit = $post->handle($jobCard, $request->validated(), $request->user());

        $response = redirect()->route('app.financial-documents.show', $credit->financial_document_id)
            ->with('status', "Credit note CN-{$credit->number} posted.");

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $credit->financial_document_id);
    }

    public function sendToTechnician(
        int $jobCard,
        UserNotificationPublisher $notifications,
        TechnicianTimerManager $timers,
        JobCardActivityLogger $activity,
    ): RedirectResponse {
        $jobCard = $this->findJobCard($jobCard, true);
        Gate::authorize('update', $jobCard);
        $technicianIds = collect([$jobCard->extra?->technician_id])
            ->merge($jobCard->scheduleEntries->pluck('user_id'))
            ->filter(fn (mixed $id): bool => (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique();

        if ($technicianIds->isEmpty()) {
            throw ValidationException::withMessages([
                'technician_id' => 'Assign at least one technician before sending this job card.',
            ]);
        }

        $jobCard->extra()->updateOrCreate(['id' => $jobCard->getKey()], [
            'sent_to_technician' => true,
            'send_to_technician_date' => now('UTC'),
        ]);
        $timers->reopenCompletedAssignments($jobCard, $technicianIds);

        $technicians = User::query()
            ->where('dealer_id', $jobCard->dealer_id)
            ->where('status', 'active')
            ->whereIn('id', $technicianIds)
            ->get();
        $technicians->each(fn (User $technician) => $notifications->publish(
            $technician,
            'job_card_assigned',
            "Job card #{$jobCard->number} assigned",
            trim("{$jobCard->registration} {$jobCard->vehicle_make} {$jobCard->vehicle_model}"),
            route('app.technician.job-cards.show', $jobCard),
            ['job_card_id' => (int) $jobCard->getKey()],
        ));
        $activity->record(
            $jobCard,
            request()->user(),
            'sent_to_technicians',
            'workflow',
            'Job card sent to assigned technicians',
            [['field' => 'Technicians', 'before' => null, 'after' => $technicians->pluck('name')->values()->all()]],
        );

        return back()->with('status', 'Job card sent to the assigned technician(s).');
    }

    public function print(int $jobCard): View
    {
        return $this->printView($jobCard, false);
    }

    public function printEstimate(int $jobCard): View
    {
        return $this->printView($jobCard, true);
    }

    public function emailEstimate(
        Request $request,
        int $jobCard,
        JobCardActivityLogger $activity,
        DealerMailSender $senders,
    ): RedirectResponse {
        $jobCard = $this->findJobCard($jobCard, true);
        Gate::authorize('update', $jobCard);
        $data = $request->validate([
            'recipient' => ['required', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:100000'],
            ...EmailMessage::attachmentRules(),
        ]);

        Mail::to($data['recipient'])->send(new JobCardEstimateMail(
            $jobCard,
            $data['subject'],
            EmailMessage::content($data['message'] ?? null, 'message', false),
            $senders->address($jobCard->dealer, $request->user()),
            $request->file('attachments', []),
        ));
        $activity->record(
            $jobCard,
            $request->user(),
            'estimate_emailed',
            'communication',
            'Repair estimate emailed',
            [
                ['field' => 'Recipient', 'before' => null, 'after' => $data['recipient']],
                ['field' => 'Subject', 'before' => null, 'after' => $data['subject']],
            ],
        );

        return back()->with('status', 'Estimate emailed successfully.');
    }

    public function edit(int $jobCard, DealerContext $dealerContext): Response
    {
        $jobCard = $this->findJobCard($jobCard, true);
        Gate::authorize('update', $jobCard);

        return $this->formResponse($jobCard, $dealerContext->id());
    }

    public function update(
        SaveJobCardRequest $request,
        int $jobCard,
        SaveJobCard $save,
    ): RedirectResponse {
        $jobCard = $this->findJobCard($jobCard);
        Gate::authorize('update', $jobCard);
        $jobCard = $save->handle($request->validated(), $request->user(), $jobCard);

        return redirect()->route('app.job-cards.show', $jobCard)
            ->with('status', "Job card #{$jobCard->number} updated.");
    }

    public function contactMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', JobCard::class);
        $search = trim((string) $request->query('search'));

        $recent = $search === '' && $request->boolean('recent');
        if (! $recent && mb_strlen($search) < 2) {
            return response()->json(['contacts' => []]);
        }

        $contacts = Contact::query()->forCurrentDealer()->where('status', 'active')
            ->when($recent, fn (Builder $query) => $query->whereIn('type', ['customer', 'both']))
            ->when($recent, fn (Builder $query) => $query->recentUse($request->user()->dealer_id, 'job_cards', 'contact_id', 'created_date', ['archived' => false]))
            ->when(! $recent, fn (Builder $matches) => $matches->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('alt_email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            }))
            ->orderBy('name')->limit($recent ? 5 : 12)->get()
            ->map(fn (Contact $contact): array => $this->contactMatch($contact));

        return response()->json(['contacts' => $contacts]);
    }

    public function vehicleMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', JobCard::class);
        $search = trim((string) $request->query('search'));
        $registration = str_replace([' ', '-'], '', strtoupper($search));
        $exact = $request->boolean('exact');

        if (mb_strlen($search) < 2 || ($exact && $registration === '')) {
            return response()->json(['vehicles' => []]);
        }

        $registrationColumn = "REPLACE(REPLACE(UPPER(registration), ' ', ''), '-', '')";
        $query = Vehicle::query()->forCurrentDealer()->with('extra')->where('status', '!=', 'deleted');

        if ($exact) {
            $query->whereRaw("{$registrationColumn} = ?", [$registration])
                ->where(fn (Builder $matches) => $matches->where('status', VehicleStatus::Sold->value)
                    ->orWhere(fn (Builder $stock) => $stock->whereIn('status', VehicleStatus::activeValues())
                        ->where(fn (Builder $archive) => $archive->where('archive', false)->orWhereNull('archive'))))
                ->orderByRaw('CASE WHEN status = ? THEN 1 ELSE 0 END', [VehicleStatus::Sold->value]);
        } else {
            $query->where(function (Builder $query) use ($search, $registration, $registrationColumn): void {
                $query->where('registration', 'like', "%{$search}%")
                    ->orWhere('chassis', 'like', "%{$search}%")
                    ->orWhere('make_name', 'like', "%{$search}%")
                    ->orWhere('model_name', 'like', "%{$search}%");

                if ($registration !== '') {
                    $query->orWhereRaw("{$registrationColumn} LIKE ?", ["%{$registration}%"]);
                }
            });
        }

        $vehicles = $query->orderByDesc('id')->limit($exact ? 1 : 12)->get();
        $vehicles->where('status', VehicleStatus::Sold->value)->load([
            'sales' => fn ($sales) => $sales->forCurrentDealer()->where('status', VehicleSaleStatus::Sold->value)->latest('id')->limit(1),
            'sales.customer' => fn ($customers) => $customers->forCurrentDealer()->where('status', 'active'),
        ]);

        if ($exact && $vehicles->isEmpty()) {
            $link = Link::query()->forCurrentDealer()->where('status', 'active')->forRegistration($registration)
                ->withWhereHas('contact', fn ($contacts) => $contacts->forCurrentDealer()->where('status', 'active'))->latest('id')->first();
            if ($link) {
                return response()->json(['vehicles' => [[
                    'id' => null, 'link_id' => $link->id, 'registration' => $link->registration, 'make' => $link->make,
                    'model' => $link->model, 'trim' => $link->trim, 'vin' => $link->vin, 'previous_registration' => $link->previous_registration,
                    'status' => 'linked', 'is_stock_vehicle' => false, 'customer' => $this->contactMatch($link->contact),
                ]]]);
            }
        }

        return response()->json(['vehicles' => $vehicles->map(function (Vehicle $vehicle): array {
            $customer = $vehicle->relationLoaded('sales') ? $vehicle->sales->first()?->customer : null;

            return [
                'id' => (int) $vehicle->getKey(),
                'registration' => $vehicle->registration,
                'make' => $vehicle->make_name,
                'model' => $vehicle->model_name,
                'trim' => $vehicle->trim,
                'vin' => $vehicle->chassis,
                'engine' => $vehicle->extra?->engine,
                'fuel' => $vehicle->extra?->fuel,
                'date_first_reg' => $vehicle->extra?->first_reg?->toDateString(),
                'previous_registration' => $vehicle->extra?->import_data['original registration']
                    ?? $vehicle->extra?->import_data['original_registration'] ?? null,
                'status' => $vehicle->status,
                'is_stock_vehicle' => $vehicle->isCurrentStock(),
                'customer' => $customer ? $this->contactMatch($customer) : null,
            ];
        })]);
    }

    public function itemMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', JobCard::class);
        $validated = $request->validate([
            'type' => ['required', 'in:part,cost'],
            'search' => ['required', 'string', 'min:2', 'max:255'],
        ]);
        $search = trim($validated['search']);
        $items = $validated['type'] === 'part'
            ? $this->partMatches($search)
            : $this->costMatches($search);

        return response()->json(['items' => $items]);
    }

    public function index(Request $request, DealerContext $dealerContext, ListViewManager $views): Response|StreamedResponse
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
            ->availableToDealer($dealerId)->where(fn ($query) => $query->whereNull('job_status')->orWhere('job_status', 'active'))
            ->where('status', 'active')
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
                'archived',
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
                'vehicle_engine',
                'contact_phone',
                'created_by',
                'priority',
                'total',
            ])
            ->where('dealer_id', $dealerId)
            ->whereIn('status', ['active', 'awaiting approval', 'closed'])
            ->where('archived', request()->boolean('archived'))
            ->with([
                'extra.technician' => fn ($query) => $query->where('dealer_id', $dealerId),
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
                ->where('status', 'active'))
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
            ->orderByDesc('id');

        $sort = $request->validate(['sort' => ['nullable', 'string', app(ListSorting::class)->rule('job_cards')]])['sort'] ?? null;

        $scheduleScope = fn (Builder $query) => $query->where('dealer_id', $dealerId)->where('status', '!=', 'deleted')
            ->when($dateFrom !== null, fn ($query) => $query->where('start', '>=', "{$dateFrom} 00:00:00"))
            ->when($dateTo !== null, fn ($query) => $query->where('start', '<=', "{$dateTo} 23:59:59"));
        $hasScheduledJobs = (clone $jobCards)->whereHas('scheduleEntries', $scheduleScope)->exists();
        $jobCards = $jobCards->withExists([
            'scheduleEntries as wip_scheduled' => $scheduleScope,
            'technicianTimeLogs as wip_running' => fn ($query) => $query->whereNull('end'),
            'technicianTimeLogs as wip_completed' => fn ($query) => $query->where('status', 'completed'),
        ]);
        $sentToTechnician = SortValue::relation($jobCards, 'extra', 'sent_to_technician');
        $alert = "(? = 1 AND NOT wip_scheduled AND job_cards.created_by = 'Automations')";
        app(ListSorting::class)->apply($jobCards, 'job_cards', $sort, ['wip' => new SortValue(
            "CASE WHEN job_cards.status = 'closed' THEN 'Closed' WHEN wip_running THEN 'Running' WHEN wip_completed THEN 'Completed by Tech' WHEN {$alert} THEN 'Alert/Event' WHEN {$sentToTechnician->sql} THEN 'Sent to Technician' ELSE 'No WIP status' END",
            [$hasScheduledJobs ? 1 : 0, ...$sentToTechnician->bindings],
        )]);
        $format = function (JobCard $jobCard) use ($hasScheduledJobs): array {
            $hasAlert = $hasScheduledJobs && ! $jobCard->wip_scheduled && $jobCard->created_by === 'Automations';
            $status = match (strtolower(trim((string) $jobCard->status))) {
                'active' => 'Active',
                'awaiting approval' => 'Awaiting approval',
                'closed' => 'Closed',
                default => ucfirst(trim((string) $jobCard->status)) ?: 'Unknown',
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
                'wip' => JobCardWip::forListing($jobCard, $hasAlert),
                'has_alert' => $hasAlert,
                'make' => $jobCard->vehicle_make ?: $jobCard->vehicle?->make_name,
                'model' => $jobCard->vehicle_model ?: $jobCard->vehicle?->model_name,
                'chassis' => $jobCard->vehicle_vin,
                'derivative' => $jobCard->vehicle_trim,
                'engine_cc' => $jobCard->vehicle_engine,
                'customer_phone' => $jobCard->contact_phone,
                'priority' => match ((int) $jobCard->priority) {
                    2 => 'High', 1 => 'Medium', default => 'Standard'
                },
                'reference' => $jobCard->extra?->reference,
                'odometer' => $jobCard->extra?->odometer === null ? null : $jobCard->extra->odometer.$jobCard->extra->odometer_type,
                'cost' => $jobCard->total,
                'type' => $jobCard->contact_id ? 'Customer' : 'Stock',
                'reg_name' => ($jobCard->registration ?: $jobCard->vehicle?->registration).'/'.($jobCard->contact_name ?: 'Stock Vehicle'),
                'technician' => $jobCard->extra?->technician?->name ?: $jobCard->extra?->technician_name,
                'technicians' => $jobCard->scheduleEntries
                    ->pluck('user.name')
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values()
                    ->all(),
                'detail_url' => route('app.job-cards.show', $jobCard),
                'edit_url' => Gate::allows('update', $jobCard)
                    ? route('app.job-cards.edit', $jobCard)
                    : null,
            ];
        };
        if ($request->route('excel')) {
            $view = $views->forListing($request->user(), 'job_cards');
            array_unshift($view['selected_columns'], ['key' => 'wip', 'label' => 'WIP']);

            return ListingExcel::query($jobCards, $format, $view);
        }
        $jobCards = $jobCards->paginate($perPage)->withQueryString()->through($format);

        return Inertia::render('App/JobCards/Index', [
            'archived' => request()->boolean('archived'),
            'management' => ['templates' => Gate::allows('create', JobCard::class) && request()->user()->hasOperationalPermission('service manager'), 'categories' => Gate::allows('update', Dealer::query()->findOrFail($dealerId))],
            'job_cards' => $jobCards,
            'list_view' => $views->forListing($request->user(), 'job_cards'),
            'filters' => [
                'sort' => $sort,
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
            'actions' => [
                'create_url' => Gate::allows('create', JobCard::class)
                    ? route('app.job-cards.create')
                    : null,
            ],
        ]);
    }

    private function findJobCard(int $id, bool $withDetails = false): JobCard
    {
        return JobCard::query()->forCurrentDealer()
            ->when($withDetails, fn (Builder $query): Builder => $query->with([
                'contact', 'creditNotes.financialDocument', 'extra.technician:id,name', 'financialDocument', 'jobCardFaults',
                'jobCardLines' => fn ($query) => $query->with('creditNoteLines')->orderBy('order')->orderBy('id'),
                'pipeline', 'vehicle', 'vehicleDetail', 'warrantyPartner', 'workCategory',
                'scheduleEntries' => fn ($query) => $query
                    ->where('status', 'active')->orderBy('start')->with('user:id,name'),
            ]))
            ->findOrFail($id);
    }

    private function formResponse(?JobCard $jobCard, int $dealerId, ?Vehicle $vehicle = null): Response
    {
        $integrationSettings = app(DealerIntegrationSettings::class);
        $dealer = Dealer::query()->findOrFail($dealerId);
        $closedPipelineEnabled = $dealer->closed_pipeline_enabled;
        $workCategories = $closedPipelineEnabled
            ? JobCardWorkCategory::query()->closedPipelines()
            : JobCardWorkCategory::query()->availableToDealer($dealerId)->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('job_status')->orWhere('job_status', 'active'));

        return Inertia::render('App/JobCards/Form', [
            'mode' => $jobCard ? 'edit' : 'create',
            'job_card' => $jobCard ? JobCardData::forForm($jobCard) : null,
            'vehicle_defaults' => $vehicle ? [
                'vehicle_id' => (int) $vehicle->getKey(),
                'is_stock_vehicle' => $vehicle->isCurrentStock(),
                'registration' => $vehicle->registration,
                'vehicle_make' => $vehicle->make_name,
                'vehicle_model' => $vehicle->model_name,
                'vehicle_trim' => $vehicle->trim,
                'vehicle_vin' => $vehicle->chassis,
                'vehicle_engine' => $vehicle->extra?->engine,
                'vehicle_fuel' => $vehicle->extra?->fuel,
                'date_first_reg' => $vehicle->extra?->first_reg?->toDateString(),
                'previous_registration' => $vehicle->extra?->import_data['original registration']
                    ?? $vehicle->extra?->import_data['original_registration'] ?? null,
                'odometer' => $vehicle->extra?->odometer !== null ? (int) $vehicle->extra->odometer : null,
                'odometer_type' => in_array(strtolower(trim((string) $vehicle->extra?->odometer_type)), ['m', 'mi', 'mile', 'miles'], true) ? 'miles' : 'km',
            ] : null,
            'action' => $jobCard
                ? route('app.job-cards.update', $jobCard)
                : route('app.job-cards.store'),
            'contact_matches_url' => route('app.job-cards.contact-matches'),
            'contact_store_url' => Gate::allows('create', Contact::class) ? route('app.contacts.store') : null,
            'contact_custom_fields' => Gate::allows('create', Contact::class)
                ? app(DealerCustomFieldManager::class)->definitions($dealerId, 'contacts') : [],
            'vehicle_matches_url' => route('app.job-cards.vehicle-matches'),
            'item_matches_url' => route('app.job-cards.item-matches'),
            'can_create_cost' => Gate::allows('create', Cost::class),
            'can_create_part' => Gate::allows('create', \App\Models\Part::class),
            'templates' => JobCardTemplate::query()->forDealer($dealerId)->where('status', 'active')->orderBy('title')->get(['id', 'title']),
            'health_checks' => $dealer->health_check_enabled && request()->user()->hasOperationalPermission(['service advisor', 'service manager'])
                ? app(WorkshopHealthChecks::class)->options($dealerId)->get(['id', 'name']) : [],
            'template_store_url' => Gate::allows('create', JobCard::class) && request()->user()->hasOperationalPermission('service manager')
                ? route('app.job-card-templates.store')
                : null,
            'motorcheck' => [
                'enabled' => $integrationSettings->motorcheckAvailable($dealerId),
                'lookup_url' => route('app.vehicles.motorcheck-lookup'),
            ],
            'job_date' => now(config('h2o.display_timezone'))->format('Y-m-d\TH:i'),
            'pipelines' => JobCardPipeline::query()->forDealer($dealerId)
                ->where('status', 'active')->orderByDesc('is_default')->orderBy('name')
                ->get(['id', 'name', 'is_default']),
            'closed_pipeline_enabled' => $closedPipelineEnabled,
            'work_categories' => $workCategories->orderBy('name')->get(['id', 'name', 'mandatory']),
            'warranty_partners' => PaymentPartner::query()->forDealer($dealerId)
                ->warrantyProviders()->orderBy('name')->get(['id', 'name']),
            'technicians' => User::query()->forDealer($dealerId)->where('status', 'active')
                ->where(function (Builder $query): void {
                    $query->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = ?", ['technician'])
                        ->orWhere(function (Builder $query): void {
                            $query->whereRaw("TRIM(COALESCE(type, '')) = ''")
                                ->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) = ?", ['technician']);
                        });
                })->orderBy('display_order')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function printView(int $id, bool $estimate): View
    {
        $jobCard = $this->findJobCard($id, true);
        Gate::authorize('view', $jobCard);

        return view('job-cards.print', [
            'jobCard' => $jobCard,
            'dealer' => $jobCard->dealer,
            'estimate' => $estimate,
            'instructionsText' => JobCardData::plainText($jobCard->extra?->instructions),
        ]);
    }

    private function partMatches(string $search): array
    {
        return Part::query()->forCurrentDealer()->where('status', 'active')->with('extra.serviceVatType')
            ->where(fn (Builder $query) => $query->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"))
            ->orderByRaw('CASE WHEN LOWER(TRIM(code)) = ? OR LOWER(TRIM(name)) = ? THEN 0 ELSE 1 END', [mb_strtolower($search), mb_strtolower($search)])
            ->orderBy('code')->limit(12)->get()
            ->map(fn (Part $part): array => [
                'id' => (int) $part->getKey(),
                'code' => $part->code,
                'description' => $part->name,
                'unit_price_net' => $part->extra?->price ?? '0.00',
                'vat_type_id' => $part->extra?->service_vat_type_id
                    ? (int) $part->extra->service_vat_type_id
                    : null,
                'vat_rate' => $part->extra?->serviceVatType?->rate
                    ?? $part->extra?->service_vat
                    ?? '23.00',
                'meta' => (float) $part->stock <= 0 ? 'Out of stock · add stock through Buy Parts' : "Stock {$part->stock}",
            ])->all();
    }

    private function costMatches(string $search): array
    {
        return Cost::query()->forCurrentDealer()->where('status', 'active')
            ->with('salesVatType')
            ->where(fn (Builder $query) => $query->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%"))
            ->orderByRaw('CASE WHEN LOWER(TRIM(name)) = ? THEN 0 ELSE 1 END', [mb_strtolower($search)])
            ->orderBy('category')->orderBy('name')->limit(12)->get()
            ->map(fn (Cost $cost): array => [
                'id' => (int) $cost->getKey(),
                'code' => $cost->name,
                'description' => $cost->name,
                'unit_price_net' => $cost->default_amount,
                'vat_type_id' => $cost->sales_vat_type_id ? (int) $cost->sales_vat_type_id : null,
                'vat_rate' => $cost->vatRateFor(VatRateType::Sales),
                'meta' => $cost->category,
            ])->all();
    }

    private function contactMatch(Contact $contact): array
    {
        $name = trim((string) $contact->name)
            ?: trim(implode(' ', array_filter([$contact->first_name, $contact->last_name])))
            ?: "Contact #{$contact->getKey()}";

        return [
            'id' => (int) $contact->getKey(),
            'name' => $name,
            'email' => $contact->email,
            'alt_email' => $contact->alt_email,
            'phone' => $contact->mobile ?: $contact->phone_number,
        ];
    }
}
