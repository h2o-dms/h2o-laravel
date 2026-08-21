<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentPartners\PaymentPartnerIndexRequest;
use App\Http\Requests\PaymentPartners\StorePaymentPartnerRequest;
use App\Http\Requests\PaymentPartners\UpdatePaymentPartnerRequest;
use App\ListViews\ListViewManager;
use App\Models\PaymentPartner;
use App\PaymentPartners\PaymentPartnerData;
use App\PaymentPartners\Queries\PaymentPartnerIndexQuery;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PaymentPartnerController extends Controller
{
    public function index(
        PaymentPartnerIndexRequest $request,
        PaymentPartnerIndexQuery $query,
        ListViewManager $views,
    ): Response {
        $filters = $request->validated();
        $partners = $query->get($filters);
        $partners->through(fn (PaymentPartner $partner): array => PaymentPartnerData::forIndex($partner));

        return Inertia::render('App/PaymentPartners/Index', [
            'payment_partners' => $partners,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'capability' => $filters['capability'] ?? '',
                'xero' => $filters['xero'] ?? '',
                'status' => $filters['status'] ?? 'active',
                'sort' => $filters['sort'] ?? 'name',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'summary' => $query->summary(),
            'list_view' => $views->forListing($request->user(), 'payment_partners'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', PaymentPartner::class);

        return $this->formResponse('create', null);
    }

    public function store(
        StorePaymentPartnerRequest $request,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $partner = PaymentPartner::query()->create([
            ...$request->partnerAttributes(),
            'dealer_id' => $dealerContext->id(),
            'status' => 'active',
            'created_by_user_id' => $request->user()->getKey(),
            'updated_by_user_id' => $request->user()->getKey(),
        ]);

        return redirect()
            ->route('app.payment-partners.edit', $partner)
            ->with('status', 'Payment partner created successfully.');
    }

    public function edit(int $paymentPartner): Response
    {
        $partner = $this->findPartner($paymentPartner);

        Gate::authorize('view', $partner);

        return $this->formResponse('edit', $partner);
    }

    public function update(
        UpdatePaymentPartnerRequest $request,
        int $paymentPartner,
    ): RedirectResponse {
        $partner = $this->findPartner($paymentPartner);

        Gate::authorize('update', $partner);

        $partner->update([
            ...$request->partnerAttributes(),
            'updated_by_user_id' => $request->user()->getKey(),
        ]);

        return redirect()
            ->route('app.payment-partners.edit', $partner)
            ->with('status', 'Payment partner capabilities updated successfully.');
    }

    public function archive(int $paymentPartner): RedirectResponse
    {
        $partner = $this->findPartner($paymentPartner);

        Gate::authorize('archive', $partner);

        $partner->update([
            'status' => 'archived',
            'archived_at' => now('UTC'),
            'archived_by_user_id' => request()->user()->getKey(),
            'updated_by_user_id' => request()->user()->getKey(),
        ]);

        return redirect()
            ->route('app.payment-partners.index', ['status' => 'archived'])
            ->with('status', 'Payment partner archived. Historical references were preserved.');
    }

    public function restore(int $paymentPartner): RedirectResponse
    {
        $partner = $this->findPartner($paymentPartner);

        Gate::authorize('restore', $partner);

        $duplicateExists = PaymentPartner::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->where('name', $partner->name)
            ->whereKeyNot($partner->getKey())
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'name' => 'An active payment partner with this name already exists for the dealer.',
            ]);
        }

        $partner->update([
            'status' => 'active',
            'archived_at' => null,
            'archived_by_user_id' => null,
            'updated_by_user_id' => request()->user()->getKey(),
        ]);

        return redirect()
            ->route('app.payment-partners.edit', $partner)
            ->with('status', 'Payment partner restored successfully.');
    }

    private function findPartner(int $paymentPartner): PaymentPartner
    {
        return PaymentPartner::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->withCount('jobCardsAsWarrantyProvider')
            ->findOrFail($paymentPartner);
    }

    private function formResponse(string $mode, ?PaymentPartner $partner): Response
    {
        return Inertia::render('App/PaymentPartners/Form', [
            'mode' => $mode,
            'payment_partner' => $partner ? PaymentPartnerData::forForm($partner) : null,
            'action' => $partner
                ? route('app.payment-partners.update', $partner)
                : route('app.payment-partners.store'),
            'actions' => $partner ? [
                'can_update' => Gate::allows('update', $partner),
                'archive_url' => Gate::allows('archive', $partner)
                    ? route('app.payment-partners.archive', $partner)
                    : null,
                'restore_url' => Gate::allows('restore', $partner)
                    ? route('app.payment-partners.restore', $partner)
                    : null,
            ] : ['can_update' => true],
        ]);
    }
}
