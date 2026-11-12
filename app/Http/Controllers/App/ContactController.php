<?php

namespace App\Http\Controllers\App;

use App\Contacts\ActiveContactEmail;
use App\Contacts\ContactActivity;
use App\Contacts\ContactData;
use App\Contacts\ContactWorkspaceData;
use App\Contacts\Queries\ContactIndexQuery;
use App\CustomFields\DealerCustomFieldManager;
use App\Exports\ListingExcel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactIndexRequest;
use App\Http\Requests\Contacts\StoreContactRequest;
use App\Http\Requests\Contacts\UpdateContactRequest;
use App\Integrations\SyncXeroContact;
use App\Integrations\XeroSyncData;
use App\ListViews\ListingCounts;
use App\ListViews\ListViewManager;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Integration;
use App\Models\XeroSync;
use App\Tenancy\DealerContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    public function index(
        ContactIndexRequest $request,
        ContactIndexQuery $query,
        ListViewManager $views,
    ): Response|StreamedResponse {
        $filters = $request->validated();

        $format = fn (Contact $contact): array => ContactData::forIndex(
            $contact,
            $views->customValues($request->user(), 'contacts', $contact->custom),
        );
        if ($request->route('excel')) {
            return ListingExcel::query($query->query($filters), $format, $views->forListing($request->user(), 'contacts'));
        }
        $contacts = $query->get($filters)->through($format);

        $categoryCounts = ListingCounts::group($query->query([...$filters, 'type' => '']), 'contacts.type');
        foreach (['customer', 'supplier'] as $kind) {
            $categoryCounts[$kind] = ($categoryCounts[$kind] ?? 0) + ($categoryCounts['both'] ?? 0);
        }

        return Inertia::render('App/Contacts/Index', [
            'category_counts' => $categoryCounts,
            'contacts' => $contacts,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'inactivity' => $filters['inactivity'] ?? '',
                'sort' => $filters['sort'] ?? 'newest',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'list_view' => $views->forListing($request->user(), 'contacts'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Contact::class);

        return Inertia::render('App/Contacts/Form', [
            'mode' => 'create',
            'contact' => null,
            'action' => route('app.contacts.store'),
            'custom_fields' => app(DealerCustomFieldManager::class)->definitions((int) auth()->user()->dealer_id, 'contacts'),
        ]);
    }

    public function store(StoreContactRequest $request, DealerContext $dealerContext): RedirectResponse|JsonResponse
    {
        $contact = Contact::query()->create([
            ...$request->contactAttributes(),
            'dealer_id' => $dealerContext->id(),
            'status' => 'active',
            'comms' => [],
        ]);

        $warning = app(SyncXeroContact::class)->afterSave($contact, (int) $request->user()->id);

        if ($request->expectsJson()) {
            $data = ContactData::forIndex($contact);

            return response()->json(['contact' => [
                'id' => $data['id'], 'name' => $data['display_name'],
                'email' => $data['email'], 'alt_email' => $data['alt_email'], 'phone' => $data['phone'],
            ], 'warning' => $warning], 201);
        }

        return redirect()
            ->route('app.contacts.show', $contact)
            ->with('status', 'Contact created successfully.')
            ->with('error', $warning);
    }

    public function show(int $contact, ContactActivity $activity): Response
    {
        $contact = $this->findContact($contact, withCounts: true);

        Gate::authorize('view', $contact);

        $depositQuery = $contact->contactDeposits()->forDealer((int) $contact->dealer_id)->where('status', '!=', 'deleted');
        $depositTotal = (clone $depositQuery)->sum('amount');
        $deposits = $depositQuery->orderByDesc('created')->orderByDesc('id')->paginate(10, ['*'], 'deposits_page');
        $syncs = Gate::allows('updateAny', Integration::class) ? XeroSync::query()->forDealer($contact->dealer_id)->where('entity_type', 'deposit')
            ->whereIn('entity_id', $deposits->getCollection()->pluck('id'))->with('attempts')->get()->keyBy('entity_id') : collect();
        $deposits->through(fn (ContactDeposit $deposit): array => [
            'id' => (int) $deposit->getKey(), 'amount' => $deposit->amount, 'note' => $deposit->note,
            'cost_code' => $deposit->cost_code, 'bank_code' => $deposit->bank_code, 'bank_name' => $deposit->bank_name,
            'user_name' => $deposit->user_name, 'created' => $deposit->created?->toIso8601String(),
            'xero_status' => $deposit->xero_status, 'xero_reference' => $deposit->xero_invoice_number ?: $deposit->xero_id,
            'sent' => $deposit->sent?->toIso8601String(),
            'xero_sync' => $syncs->has($deposit->id) ? XeroSyncData::forShow($syncs[$deposit->id]) : null,
        ]);

        return Inertia::render('App/Contacts/Show', [
            'contact' => ContactData::forShow($contact),
            'contact_review_required' => $activity->requiringReview($activity->customers($contact->dealer_id)->whereKey($contact->id), $contact->dealer_id)->exists(),
            'last_mailshot_on' => $contact->last_mailshot_on?->toDateString(),
            'mailshot_url' => in_array($contact->type, ['customer', 'both'], true) && Gate::allows('update', $contact)
                ? route('app.contacts.mailshot.store', $contact) : null,
            'contact_xero_sync' => Gate::allows('updateAny', Integration::class) && ($contactSync = XeroSync::query()->forDealer($contact->dealer_id)->where('entity_type', 'contact')->where('entity_id', $contact->id)->with('attempts')->first())
                ? XeroSyncData::forShow($contactSync) : null,
            'workspace' => ContactWorkspaceData::forShow($contact),
            'deposits' => $deposits,
            'deposit_total' => (string) $depositTotal,
            'deposit_defaults' => ['cost_code' => (string) (Integration::query()->forDealer((int) $contact->dealer_id)
                ->where('name', 'intXeroContactDepositsCode')->value('value') ?? ''), 'request_uuid' => (string) Str::uuid()],
            'actions' => [
                'deposit_url' => Gate::allows('create', ContactDeposit::class) && in_array($contact->status, ['active', 'contact'], true)
                    ? route('app.contacts.deposits.store', $contact) : null,
                'edit_url' => Gate::allows('update', $contact)
                    ? route('app.contacts.edit', $contact)
                    : null,
                'archive_url' => Gate::allows('archive', $contact)
                    ? route('app.contacts.archive', $contact)
                    : null,
                'restore_url' => Gate::allows('restore', $contact)
                    ? route('app.contacts.restore', $contact)
                    : null,
            ],
        ]);
    }

    public function recordMailshot(Request $request, int $contact, ContactActivity $activity): RedirectResponse
    {
        $contact = $this->findContact($contact);
        Gate::authorize('update', $contact);
        abort_unless(in_array($contact->type, ['customer', 'both'], true), 404);

        $today = today(config('h2o.display_timezone'))->toDateString();
        $date = $request->validate(['sent_on' => ['required', 'date_format:Y-m-d', "before_or_equal:{$today}"]])['sent_on'];
        $activity->customers($contact->dealer_id)->whereKey($contact->id)
            ->where(fn ($query) => $query->whereNull('last_mailshot_on')->orWhere('last_mailshot_on', '<', $date))
            ->update(['last_mailshot_on' => $date]);

        return back()->with('status', 'Mailshot activity recorded.');
    }

    public function edit(int $contact): Response
    {
        $contact = $this->findContact($contact);

        Gate::authorize('update', $contact);

        return Inertia::render('App/Contacts/Form', [
            'mode' => 'edit',
            'contact' => ContactData::forForm($contact),
            'action' => route('app.contacts.update', $contact),
            'custom_fields' => app(DealerCustomFieldManager::class)->definitions((int) $contact->dealer_id, 'contacts', $contact->custom),
        ]);
    }

    public function update(UpdateContactRequest $request, int $contact): RedirectResponse
    {
        $contact = $this->findContact($contact);

        Gate::authorize('update', $contact);

        $contact->update($request->contactAttributes());

        $warning = app(SyncXeroContact::class)->afterSave($contact, (int) $request->user()->id);

        return redirect()
            ->route('app.contacts.show', $contact)
            ->with('status', 'Contact updated successfully.')
            ->with('error', $warning);
    }

    public function archive(int $contact): RedirectResponse
    {
        $contact = $this->findContact($contact);

        Gate::authorize('archive', $contact);

        $contact->update(['status' => 'archived']);

        return redirect()
            ->route('app.contacts.show', $contact)
            ->with('status', 'Contact archived successfully.');
    }

    public function restore(int $contact): RedirectResponse
    {
        $contact = $this->findContact($contact);

        Gate::authorize('restore', $contact);

        if (ActiveContactEmail::exists($contact->email, (int) $contact->dealer_id, (int) $contact->getKey())) {
            throw ValidationException::withMessages([
                'email' => ActiveContactEmail::MESSAGE,
            ]);
        }

        if (ActiveContactEmail::exists((string) $contact->alt_email, (int) $contact->dealer_id, (int) $contact->getKey())) {
            throw ValidationException::withMessages([
                'alt_email' => ActiveContactEmail::MESSAGE,
            ]);
        }

        $contact->update(['status' => 'active']);

        return redirect()
            ->route('app.contacts.show', $contact)
            ->with('status', 'Contact restored successfully.');
    }

    private function findContact(int $contact, bool $withCounts = false): Contact
    {
        return Contact::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->when($withCounts, fn ($query) => $query->withCount([
                'leads',
                'sales',
                'jobCards',
                'partPurchases',
                'partSales',
            ]))
            ->findOrFail($contact);
    }
}
