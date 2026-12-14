<?php

namespace App\Http\Controllers\App;

use App\Contacts\ActiveContactEmail;
use App\CustomFields\DealerCustomFieldManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Leads\LeadIndexRequest;
use App\Http\Requests\Leads\StoreLeadRequest;
use App\Http\Requests\Leads\UpdateLeadRequest;
use App\Jobs\SendBrowserPush;
use App\Leads\ConvertLeadToContact;
use App\Leads\LeadData;
use App\Leads\LeadSource;
use App\Leads\LeadStatus;
use App\Leads\Queries\LeadIndexQuery;
use App\Leads\SalespersonOptions;
use App\ListViews\ListingCounts;
use App\ListViews\ListViewManager;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Vehicle;
use App\Tenancy\DealerContext;
use App\Vehicles\VehiclePhotos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class LeadController extends Controller
{
    public function index(
        LeadIndexRequest $request,
        LeadIndexQuery $query,
        SalespersonOptions $salespersonOptions,
        DealerContext $dealerContext,
        ListViewManager $views,
    ): Response {
        $filters = $request->filters();
        $leads = $query->get($filters);

        return Inertia::render('App/Leads/Index', [
            'category_counts' => ListingCounts::group($query->query([...$filters, 'status' => 'all']), 'status'),
            'filters' => $filters,
            'leads' => $leads->through(fn (Lead $lead): array => LeadData::forIndex(
                $lead,
                $views->customValues($request->user(), 'leads', $lead->custom),
            )),
            'statuses' => LeadStatus::options(),
            'sources' => LeadSource::options(),
            'salespeople' => $salespersonOptions->forDealer($dealerContext->id()),
            'list_view' => $views->forListing($request->user(), 'leads'),
        ]);
    }

    public function create(
        Request $request,
        SalespersonOptions $salespersonOptions,
        DealerContext $dealerContext,
    ): Response {
        Gate::authorize('create', Lead::class);

        $contact = $request->integer('contact')
            ? Contact::query()
                ->forCurrentDealer()
                ->where('status', 'active')
                ->find($request->integer('contact'))
            : null;
        $lead = new Lead([
            'customer_id' => $contact?->getKey(),
            'source' => null,
            'address' => ['country' => 'Ireland'],
        ]);
        $lead->setRelation('customer', $contact);

        return $this->formResponse(
            'create',
            $lead,
            route('app.leads.store'),
            $salespersonOptions,
            $dealerContext,
        );
    }

    public function store(StoreLeadRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $lead = Lead::query()->create([
            ...$request->leadAttributes(),
            'dealer_id' => $dealerContext->id(),
            'status' => LeadStatus::Active->value,
            'created_date' => now(),
        ]);

        $this->notifyAssignedSalesperson($lead, $request->user()->id);

        return redirect()
            ->route('app.leads.show', $lead)
            ->with('status', 'Lead created successfully.');
    }

    public function show(int $lead): Response
    {
        $lead = $this->findLead($lead, withDetails: true);

        Gate::authorize('view', $lead);

        $leadData = LeadData::forShow($lead);
        $leadData['documents'] = $lead->leadDocuments->map(fn ($document): array => [
            'id' => (int) $document->getKey(),
            'name' => (string) $document->name,
            'mime' => $document->mime,
            'size' => $document->size,
            'created_at' => $document->created?->toIso8601String(),
            'created_by' => $document->createdBy?->name,
            'download_url' => route('app.leads.documents.download', [$lead, $document]),
            'delete_url' => Gate::allows('update', $lead)
                ? route('app.leads.documents.destroy', [$lead, $document])
                : null,
        ])->values()->all();

        return Inertia::render('App/Leads/Show', [
            'lead' => $leadData,
            'actions' => [
                'edit_url' => Gate::allows('update', $lead) ? route('app.leads.edit', $lead) : null,
                'close_url' => Gate::allows('close', $lead) ? route('app.leads.close', $lead) : null,
                'convert_url' => Gate::allows('convert', $lead) ? route('app.leads.convert', $lead) : null,
                'add_vehicle_url' => Gate::allows('update', $lead) ? route('app.leads.vehicles.store', $lead) : null,
                'add_note_url' => Gate::allows('update', $lead) ? route('app.leads.notes.store', $lead) : null,
                'document_upload_url' => Gate::allows('update', $lead)
                    ? route('app.leads.documents.store', $lead)
                    : null,
                'vehicle_matches_url' => Gate::allows('update', $lead) ? route('app.leads.vehicle-matches') : null,
                'create_quote_url' => Gate::allows('create', Quote::class) && $lead->status === LeadStatus::Active->value
                    ? route('app.quotes.create', ['lead_id' => $lead->getKey()])
                    : null,
            ],
        ]);
    }

    public function edit(
        int $lead,
        SalespersonOptions $salespersonOptions,
        DealerContext $dealerContext,
    ): Response {
        $lead = $this->findLead($lead);

        Gate::authorize('update', $lead);

        return $this->formResponse(
            'edit',
            $lead,
            route('app.leads.update', $lead),
            $salespersonOptions,
            $dealerContext,
        );
    }

    public function update(UpdateLeadRequest $request, int $lead): RedirectResponse
    {
        $lead = $this->findLead($lead);

        Gate::authorize('update', $lead);

        $lead->update($request->leadAttributes());
        if ($lead->wasChanged('salesperson_id')) {
            $this->notifyAssignedSalesperson($lead, $request->user()->id);
        }

        return redirect()
            ->route('app.leads.show', $lead)
            ->with('status', 'Lead updated successfully.');
    }

    public function close(Request $request, int $lead): HttpResponse
    {
        $lead = $this->findLead($lead);

        Gate::authorize('close', $lead);

        $lead->update([
            'status' => LeadStatus::Closed->value,
            'closed_at' => now(),
            'updated_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()
            ->route('app.leads.show', $lead)
            ->with('status', 'Lead closed successfully.');
    }

    public function convert(Request $request, int $lead, ConvertLeadToContact $converter): HttpResponse
    {
        $lead = $this->findLead($lead);

        Gate::authorize('convert', $lead);

        $contact = $converter->handle($lead);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()
            ->route('app.leads.show', $lead)
            ->with('status', "Lead converted and linked to {$contact->first_name} {$contact->last_name}.");
    }

    private function notifyAssignedSalesperson(Lead $lead, int $actorId): void
    {
        if (! $lead->salesperson_id || (int) $lead->salesperson_id === $actorId) {
            return;
        }

        $salesperson = $lead->salesperson()->where('dealer_id', $lead->dealer_id)->where('status', 'active')->first();
        if ($salesperson) {
            SendBrowserPush::notify($salesperson, 'leads', 'New lead assigned', route('app.leads.show', $lead, false));
        }
    }

    public function contactMatches(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Lead::class);

        $email = ActiveContactEmail::normalize($request->query('email'));
        $leadId = $request->integer('lead');

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['contacts' => [], 'open_leads' => []]);
        }

        $contacts = Contact::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->where(function (Builder $query) use ($email): void {
                $query->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                    ->orWhereRaw('LOWER(TRIM(alt_email)) = ?', [$email]);
            })
            ->limit(5)
            ->get()
            ->map(fn (Contact $contact): array => [
                'id' => (int) $contact->getKey(),
                'name' => trim($contact->name ?: "{$contact->first_name} {$contact->last_name}"),
                'first_name' => $contact->first_name,
                'last_name' => $contact->last_name,
                'email' => $contact->email,
                'alt_email' => $contact->alt_email,
                'mobile_number' => $contact->mobile,
                'phone_number' => $contact->phone_number,
                'address' => $this->addressData($contact->address ?? []),
                'url' => route('app.contacts.show', $contact),
            ]);
        $openLeads = Lead::query()
            ->forCurrentDealer()
            ->where('status', LeadStatus::Active->value)
            ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
            ->when($leadId > 0, fn ($query) => $query->whereKeyNot($leadId))
            ->limit(5)
            ->get()
            ->map(fn (Lead $lead): array => [
                'id' => (int) $lead->getKey(),
                'name' => trim("{$lead->first_name} {$lead->last_name}"),
                'url' => route('app.leads.show', $lead),
            ]);

        return response()->json([
            'contacts' => $contacts,
            'open_leads' => $openLeads,
        ]);
    }

    public function vehicleMatches(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Lead::class);

        $term = trim((string) $request->query('search'));
        $vehicles = Vehicle::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->when($term !== '', function ($query) use ($term): void {
                $search = '%'.$term.'%';
                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('registration', 'like', $search)
                        ->orWhere('make_name', 'like', $search)
                        ->orWhere('model_name', 'like', $search)
                        ->orWhere('trim', 'like', $search);
                });
            })
            ->with('extra:id,image,year')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn ($vehicle): array => [
                'id' => (int) $vehicle->getKey(),
                'registration' => $vehicle->registration,
                'make' => $vehicle->make_name,
                'model' => $vehicle->model_name,
                'trim' => $vehicle->trim,
                'status' => $vehicle->status,
                'year' => $vehicle->extra?->year,
                'image' => VehiclePhotos::url($vehicle, $vehicle->extra?->image),
            ]);

        return response()->json(['vehicles' => $vehicles]);
    }

    private function findLead(int $lead, bool $withDetails = false): Lead
    {
        return Lead::query()
            ->forCurrentDealer()
            ->whereIn('status', array_column(LeadStatus::options(), 'value'))
            ->with(['customer', 'salesperson'])
            ->when($withDetails, fn ($query) => $query
                ->with([
                    'leadVehicles' => fn ($query) => $query
                        ->where('status', 'active')
                        ->with(['vehicle.extra'])
                        ->orderByDesc('saved')
                        ->orderByDesc('id'),
                    'notes' => fn ($query) => $query
                        ->where('status', 'active')
                        ->with('author')
                        ->orderByDesc('created_at')
                        ->orderByDesc('id'),
                    'leadDocuments' => fn ($query) => $query
                        ->with('createdBy')
                        ->orderByDesc('created')
                        ->orderByDesc('id'),
                ])
                ->withCount(['quotes', 'reminders']))
            ->findOrFail($lead);
    }

    private function formResponse(
        string $mode,
        Lead $lead,
        string $action,
        SalespersonOptions $salespersonOptions,
        DealerContext $dealerContext,
    ): Response {
        return Inertia::render('App/Leads/Form', [
            'mode' => $mode,
            'lead' => LeadData::forForm($lead),
            'action' => $action,
            'sources' => LeadSource::options(),
            'salespeople' => $salespersonOptions->forDealer($dealerContext->id()),
            'contact_matches_url' => route('app.leads.contact-matches'),
            'custom_fields' => app(DealerCustomFieldManager::class)->definitions(
                $dealerContext->id(),
                'lead manager',
                $lead->custom,
            ),
        ]);
    }

    private function addressData(array $address): array
    {
        return [
            'line_1' => (string) ($address['address line 1'] ?? ''),
            'line_2' => (string) ($address['address line 2'] ?? ''),
            'town' => (string) ($address['town'] ?? ''),
            'county' => (string) ($address['county'] ?? ''),
            'postcode' => (string) ($address['postcode'] ?? ''),
            'country' => (string) ($address['country'] ?? ''),
        ];
    }
}
