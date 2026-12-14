<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\QuoteIndexRequest;
use App\Http\Requests\Quotes\StoreQuoteRequest;
use App\Http\Requests\Quotes\UpdateQuoteRequest;
use App\Integrations\DealerIntegrationSettings;
use App\JobCards\WorkshopHealthChecks;
use App\ListViews\ListViewManager;
use App\Models\Apr;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\Quote;
use App\Models\QuoteTemplate;
use App\Models\Sale;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Quotes\Queries\QuoteIndexQuery;
use App\Quotes\QuoteConversion;
use App\Quotes\QuoteData;
use App\Quotes\QuoteLineType;
use App\Quotes\SaveQuote;
use App\VatRates\VatRateType;
use App\Vehicles\VehicleOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

final class QuoteController extends Controller
{
    public function index(
        QuoteIndexRequest $request,
        QuoteIndexQuery $query,
        ListViewManager $views,
    ): Response {
        $filters = $request->validated();
        $quotes = $query->get($filters);
        $quotes->through(fn (Quote $quote): array => QuoteData::forIndex($quote));

        return Inertia::render('App/Quotes/Index', [
            'quotes' => $quotes,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'lead_id' => isset($filters['lead_id']) ? (int) $filters['lead_id'] : null,
                'status' => $filters['status'] ?? '',
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
                'sort' => $filters['sort'] ?? 'newest',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'summary' => $query->summary(),
            'list_view' => $views->forListing($request->user(), 'quotes'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Quote::class);

        if ($request->integer('health_check_job') > 0) {
            $job = JobCard::query()->forCurrentDealer()->findOrFail($request->integer('health_check_job'));
            Gate::authorize('view', $job);
            abort_unless($job->dealer->health_check_enabled && $job->contact_id, 404);
            $checks = app(WorkshopHealthChecks::class);
            $check = $checks->assigned($job)->whereNotNull('completed_at')->where('quote_id', 0)->first() ?? abort(404);
            $lines = $checks->quoteItems($check);
            abort_if($lines === [], 404);

            return $this->formResponse(healthCheck: $job, inspectionItems: array_slice($lines, 0, 100));
        }

        $lead = $request->integer('lead_id') > 0
            ? Lead::query()
                ->forCurrentDealer()
                ->where('status', 'active')
                ->findOrFail($request->integer('lead_id'))
            : null;
        $vehicle = $request->integer('vehicle_id') > 0
            ? Vehicle::query()
                ->forCurrentDealer()
                ->whereIn('status', ['stock', 'awaiting invoice', 'awaiting approval', 'booked'])
                ->with(['extra', 'vatType'])
                ->findOrFail($request->integer('vehicle_id'))
            : null;

        $contact = ! $lead && $request->integer('contact_id') > 0
            ? Contact::query()->forCurrentDealer()->whereIn('status', ['active', 'contact'])
                ->whereIn('type', ['customer', 'both'])->findOrFail($request->integer('contact_id'))
            : null;

        return $this->formResponse(initialLead: $lead, initialVehicle: $vehicle, initialContact: $contact);
    }

    public function store(StoreQuoteRequest $request, SaveQuote $save): RedirectResponse
    {
        $data = $request->validated();
        $quote = isset($data['health_check_job_id'])
            ? $this->saveHealthCheckQuote($request, $data, $save)
            : $save->handle($data, $request->user());

        return redirect()
            ->route('app.quotes.show', $quote)
            ->with('status', 'Quote created. Prices and tax were calculated on the server.');
    }

    private function saveHealthCheckQuote(StoreQuoteRequest $request, array $data, SaveQuote $save): Quote
    {
        $job = JobCard::query()->forCurrentDealer()->findOrFail($data['health_check_job_id']);
        Gate::authorize('view', $job);
        abort_unless($job->dealer->health_check_enabled, 404);
        $checks = app(WorkshopHealthChecks::class);
        $path = null;
        try {
            return DB::transaction(function () use ($request, $data, $save, $job, $checks, &$path): Quote {
                $job = JobCard::query()->forCurrentDealer()->lockForUpdate()->findOrFail($job->id);
                $assigned = $checks->assigned($job)->whereNotNull('completed_at')->lockForUpdate()->first() ?? abort(404);
                if ($assigned->quote_id || $checks->quoteItems($assigned) === []
                    || (int) ($data['contact_id'] ?? 0) !== (int) $job->contact_id || ($data['type'] ?? '') !== 'service') {
                    throw ValidationException::withMessages(['health_check_job_id' => 'This inspection already has a quote or its customer has changed. Open the health check again.']);
                }
                $quote = $save->handle($data, $request->user());
                $pdf = $checks->pdf($job, $assigned);
                $path = "dealers/{$job->dealer_id}/quotes/{$quote->id}/".Str::uuid().'.pdf';
                abort_unless(Storage::disk('local')->put($path, $pdf), 500, 'Unable to save the inspection PDF.');
                $quote->documents()->create([
                    'dealer_id' => $job->dealer_id, 'category' => 'attachment', 'name' => 'health-check.pdf',
                    'storage_disk' => 'local', 'storage_key' => $path, 'mime' => 'application/pdf', 'size' => strlen($pdf),
                    'uploaded_by_user_id' => $request->user()->id,
                ]);
                $checks->assigned($job)->update(['quote_id' => $quote->id]);

                return $quote;
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    public function show(int $quote): Response
    {
        $quote = $this->findQuote($quote, withDetails: true);
        Gate::authorize('view', $quote);

        return Inertia::render('App/Quotes/Show', [
            'quote' => QuoteData::forShow($quote),
            'workflow' => $this->workflowData($quote),
            'actions' => [
                'edit_url' => Gate::allows('update', $quote)
                    ? route('app.quotes.edit', $quote)
                    : null,
                'document_upload_url' => Gate::allows('update', $quote)
                    ? route('app.quotes.documents.store', $quote)
                    : null,
                'print_url' => route('app.quotes.print', $quote),
                'copy_url' => Gate::allows('create', Quote::class) ? route('app.quotes.copy', $quote) : null,
            ],
        ]);
    }

    public function edit(int $quote): Response
    {
        $quote = $this->findQuote($quote, withDetails: true);
        Gate::authorize('update', $quote);

        return $this->formResponse($quote);
    }

    public function print(int $quote): View
    {
        $quote = $this->findQuote($quote, withDetails: true);
        Gate::authorize('view', $quote);

        Quote::withoutTimestamps(function () use ($quote): void {
            $quote->updateQuietly(['printed_at' => now('UTC')]);
        });

        return view('quotes.print', [
            'quote' => $quote,
            'dealer' => $quote->dealer,
            'document' => QuoteData::documentLabel($quote),
        ]);
    }

    public function update(UpdateQuoteRequest $request, int $quote, SaveQuote $save): RedirectResponse
    {
        $quote = $this->findQuote($quote);
        $quote = $save->handle($request->validated(), $request->user(), $quote);

        return redirect()
            ->route('app.quotes.show', $quote)
            ->with('status', 'Quote updated without changing its number or version.');
    }

    public function leadMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', Quote::class);
        $search = trim((string) $request->query('search'));

        if (mb_strlen($search) < 2) {
            return response()->json(['leads' => []]);
        }

        $leads = Lead::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->where(function (Builder $query) use ($search): void {
                $query->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('mobile_number', 'like', "%{$search}%")
                    ->orWhereRaw("CONCAT(first_name, ' ', COALESCE(last_name, '')) LIKE ?", ["%{$search}%"]);
            })
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(12)
            ->get()
            ->map(fn (Lead $lead): array => $this->leadPayload($lead));

        return response()->json(['leads' => $leads]);
    }

    public function itemMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', Quote::class);
        $data = $request->validate([
            'type' => ['required', 'string', 'in:stock,part,cost'],
            'search' => ['required', 'string', 'min:2', 'max:255'],
        ]);
        $search = trim($data['search']);

        $items = match ($data['type']) {
            'stock' => $this->vehicleMatches($search),
            'part' => $this->partMatches($search),
            'cost' => $this->costMatches($search),
        };

        return response()->json(['items' => $items]);
    }

    private function findQuote(int $quote, bool $withDetails = false): Quote
    {
        return Quote::query()
            ->forCurrentDealer()
            ->when($withDetails, fn (Builder $query): Builder => $query
                ->with([
                    'apr',
                    'createdBy:id,name',
                    'dealer',
                    'documents' => fn ($query) => $query->orderBy('category')->orderBy('name'),
                    'lead',
                    'quoteLines',
                ])
                ->withCount(['documents', 'quoteLines']))
            ->findOrFail($quote);
    }

    private function formResponse(
        ?Quote $quote = null,
        ?Lead $initialLead = null,
        ?Vehicle $initialVehicle = null,
        ?JobCard $healthCheck = null,
        array $inspectionItems = [],
        ?Contact $initialContact = null,
    ): Response {
        $vatRate = VatType::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->where('type', 'sales')
            ->orderByDesc('rate')
            ->value('rate') ?? '23.00';

        return Inertia::render('App/Quotes/Form', [
            'mode' => $quote ? 'edit' : 'create',
            'quote' => $quote ? QuoteData::forForm($quote) : null,
            'initial_lead' => $initialLead ? $this->leadPayload($initialLead) : null,
            'initial_contact' => $initialContact ? [
                'id' => $initialContact->id,
                'name' => trim($initialContact->name ?: "{$initialContact->first_name} {$initialContact->last_name}"),
            ] : null,
            'health_check' => $healthCheck ? ['job_id' => $healthCheck->id, 'contact_id' => $healthCheck->contact_id, 'contact_name' => $healthCheck->contact_name] : null,
            'initial_lines' => $initialVehicle ? [$this->vehiclePayload($initialVehicle)]
                : ($healthCheck ? $this->inspectionLines($inspectionItems, $healthCheck->dealer_id, (string) $vatRate) : []),
            'action' => $quote
                ? route('app.quotes.update', $quote)
                : route('app.quotes.store'),
            'lead_matches_url' => route('app.quotes.lead-matches'),
            'customer_matches_url' => route('app.quotes.customer-matches'),
            'item_matches_url' => route('app.quotes.item-matches'),
            'line_types' => QuoteLineType::options(),
            'default_vat_rate' => (string) $vatRate,
            'document_date' => now(config('h2o.display_timezone'))->toDateString(),
            'aprs' => Apr::query()
                ->selectable()
                ->orderBy('name')
                ->get()
                ->map(fn (Apr $apr): array => [
                    'id' => (int) $apr->getKey(),
                    'name' => $apr->name,
                    'periods' => $apr->periods ?? [],
                ]),
            'templates' => QuoteTemplate::query()
                ->forCurrentDealer()
                ->where('status', 'active')
                ->orderBy('title')
                ->get()
                ->map(fn (QuoteTemplate $template): array => [
                    'id' => (int) $template->getKey(),
                    'title' => $template->title,
                    'lines' => $this->templateLines($template->lines ?? []),
                    'delete_url' => route('app.quotes.templates.destroy', $template),
                ]),
            'template_store_url' => route('app.quotes.templates.store'),
            'motorcheck' => [
                'enabled' => app(DealerIntegrationSettings::class)->motorcheckAvailable((int) auth()->user()->dealer_id),
                'lookup_url' => route('app.vehicles.motorcheck-lookup'),
            ],
        ]);
    }

    private function workflowData(Quote $quote): array
    {
        $target = QuoteConversion::target($quote);
        $route = match ($quote->converted_type) {
            'sale' => 'app.vehicle-sales.show', 'job' => 'app.job-cards.show', 'parts' => 'app.part-sales.show', default => null,
        };
        $options = $quote->type === 'sales' && Gate::allows('create', Sale::class)
            ? app(VehicleOptions::class)->forDealer((int) $quote->dealer_id) : [];
        $customer = $quote->lead?->customer;

        return [
            'conversion' => $target ? ['type' => $quote->converted_type, 'id' => (int) $target->getKey(),
                'url' => Gate::allows('view', $target) ? route($route, $target) : null] : null,
            'convert_url' => ! $target ? route('app.quotes.convert', $quote) : null,
            'contact_url' => Gate::allows('update', $quote) && $quote->lead?->status === 'active'
                ? route('app.quotes.contact', $quote) : null,
            'contact_matches_url' => route('app.quotes.contact-matches', $quote),
            'contact' => $customer && (int) $customer->dealer_id === (int) $quote->dealer_id ? [
                'id' => (int) $customer->getKey(), 'name' => trim($customer->name ?: "{$customer->first_name} {$customer->last_name}"),
            ] : null,
            'can_sale' => $quote->type === 'sales' && Gate::allows('create', Sale::class),
            'can_job' => $quote->type === 'service' && Gate::allows('create', JobCard::class),
            'can_parts' => $quote->type === 'service' && Gate::allows('create', PartSale::class),
            'vehicles' => $quote->quoteLines->where('item_type', 'stock')->map(fn ($line): array => [
                'id' => (int) $line->item_id, 'name' => $line->description,
            ])->unique('id')->values()->all(),
            'salespeople' => $options['salespeople'] ?? [],
            'salesperson_id' => $quote->lead?->salesperson_id ?: auth()->id(),
            'vat_types' => $options ? VatType::query()->forCurrentDealer()->where('status', 'active')
                ->where('type', 'sales')->where('applies_to_vehicles', true)->get(['id', 'name', 'scheme']) : [],
            'trade_in_vehicle_types' => $options['vehicle_types'] ?? [],
            'trade_in_vat_types' => collect($options['vat_types'] ?? [])->where('scheme', 'margin')->values()->all(),
        ];
    }

    private function leadPayload(Lead $lead): array
    {
        $name = trim(implode(' ', array_filter([$lead->first_name, $lead->last_name])));

        return [
            'id' => (int) $lead->getKey(),
            'name' => $name !== '' ? $name : "Lead #{$lead->getKey()}",
            'email' => $lead->email,
            'phone' => $lead->mobile_number ?: $lead->phone_number,
        ];
    }

    private function vehicleMatches(string $search): array
    {
        return Vehicle::query()
            ->forCurrentDealer()
            ->whereIn('status', ['stock', 'awaiting invoice', 'awaiting approval', 'booked'])
            ->with(['extra', 'vatType'])
            ->where(function (Builder $query) use ($search): void {
                $query->where('registration', 'like', "%{$search}%")
                    ->orWhere('make_name', 'like', "%{$search}%")
                    ->orWhere('model_name', 'like', "%{$search}%")
                    ->orWhere('chassis', 'like', "%{$search}%");
            })
            ->orderBy('registration')
            ->limit(12)
            ->get()
            ->map(fn (Vehicle $vehicle): array => $this->vehiclePayload($vehicle))
            ->all();
    }

    private function vehiclePayload(Vehicle $vehicle): array
    {
        $title = trim(implode(' ', array_filter([
            $vehicle->make_name,
            $vehicle->model_name,
            $vehicle->registration,
        ])));
        $detail = implode('; ', array_filter([
            $vehicle->trim,
            $vehicle->extra?->colour,
            $vehicle->extra?->odometer
                ? $vehicle->extra->odometer.' '.$vehicle->extra->odometer_type
                : null,
            $vehicle->extra?->year,
        ]));

        return [
            'id' => (int) $vehicle->getKey(),
            'item_type' => QuoteLineType::Stock->value,
            'item_id' => (int) $vehicle->getKey(),
            'item_code' => (string) $vehicle->registration,
            'code' => (string) $vehicle->registration,
            'description' => $title,
            'additional_description' => $detail,
            'quantity' => '1.000',
            'unit_price_net' => (string) $vehicle->sticker_price,
            'discount_rate' => '0.00',
            'vat_type_id' => $vehicle->vat_type_id ? (int) $vehicle->vat_type_id : null,
            'vat_rate' => (string) ($vehicle->vatType?->rate ?? '0.00'),
            'meta' => (string) $vehicle->status,
        ];
    }

    private function partMatches(string $search): array
    {
        return Part::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->with('extra.retailVatType')
            ->where(function (Builder $query) use ($search): void {
                $query->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            })
            ->orderBy('code')
            ->limit(12)
            ->get()
            ->map(fn (Part $part): array => [
                'id' => (int) $part->getKey(),
                'code' => $part->code,
                'description' => $part->name,
                'additional_description' => trim($part->code.' '.$part->name),
                'unit_price_net' => $part->extra?->price ?? '0.00',
                'vat_type_id' => $part->extra?->retail_vat_type_id
                    ? (int) $part->extra->retail_vat_type_id
                    : null,
                'vat_rate' => $part->extra?->retailVatType?->rate
                    ?? $part->extra?->retail_vat
                    ?? '23.00',
                'meta' => 'Stock '.$part->stock,
            ])
            ->all();
    }

    private function inspectionLines(array $items, int $dealer, string $vatRate): array
    {
        $costs = Cost::query()->forDealer($dealer)->where('status', 'active')->where('category_key', 'service_aftersales')
            ->whereIn('id', array_filter(array_column($items, 'costId')))->with('salesVatType')->get()->keyBy('id');
        $lines = [];
        foreach ($items as $item) {
            $lines[] = [
                'item_type' => 'freetype', 'description' => mb_substr(trim($item['quoteInfo'] ?? '') ?: $item['title'], 0, 1000),
                'additional_description' => $item['note'] ?? '', 'vat_rate' => $vatRate, 'health_severity' => $item['severity'],
            ];
            $cost = $costs->get($item['costId'] ?? 0);
            $vat = $cost?->salesVatType;
            if ($vat && (int) $vat->dealer_id === $dealer && $vat->status === 'active' && $vat->type === 'sales') {
                $lines[] = [
                    'item_type' => 'cost', 'item_id' => $cost->id, 'item_code' => $cost->category,
                    'description' => $cost->name, 'additional_description' => $cost->description,
                    'quantity' => number_format(max(0.01, min(999.99, (float) ($item['costQty'] ?? 1))), 2, '.', ''),
                    'unit_price_net' => $cost->default_amount, 'vat_type_id' => $vat->id, 'vat_rate' => $vat->rate,
                    'health_severity' => $item['severity'],
                ];
            }
        }

        return array_slice($lines, 0, 100);
    }

    private function costMatches(string $search): array
    {
        return Cost::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->with('salesVatType')
            ->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            })
            ->orderBy('category')
            ->orderBy('name')
            ->limit(12)
            ->get()
            ->map(fn (Cost $cost): array => [
                'id' => (int) $cost->getKey(),
                'code' => $cost->category,
                'description' => $cost->name,
                'additional_description' => $cost->description,
                'unit_price_net' => $cost->default_amount,
                'vat_type_id' => $cost->sales_vat_type_id ? (int) $cost->sales_vat_type_id : null,
                'vat_rate' => $cost->vatRateFor(VatRateType::Sales),
                'meta' => $cost->category,
            ])
            ->all();
    }

    private function templateLines(array $lines): array
    {
        return collect($lines)
            ->filter(fn (mixed $line): bool => is_array($line))
            ->map(fn (array $line): array => [
                'item_type' => $line['item_type'] ?? $line['lineType'] ?? 'freetype',
                'item_id' => (int) ($line['item_id'] ?? $line['lineLink'] ?? 0) ?: null,
                'item_code' => $line['item_code'] ?? $line['lineCode'] ?? '',
                'description' => $line['description'] ?? $line['lineDescription'] ?? '',
                'additional_description' => $line['additional_description']
                    ?? $line['lineAdditionalDescription']
                    ?? '',
                'quantity' => (string) ($line['quantity'] ?? $line['lineQTY'] ?? '1.000'),
                'unit_price_net' => (string) ($line['unit_price_net'] ?? $line['linePrice'] ?? '0.00'),
                'discount_rate' => (string) ($line['discount_rate'] ?? $line['lineDiscount'] ?? '0.00'),
                'vat_type_id' => (int) ($line['vat_type_id'] ?? $line['lineVatId'] ?? 0) ?: null,
                'vat_rate' => (string) ($line['vat_rate'] ?? $line['lineVAT'] ?? '0.00'),
            ])
            ->values()
            ->all();
    }
}
