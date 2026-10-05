<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\SyncXeroRecord;
use App\Integrations\XeroAccountingClient;
use App\Integrations\XeroSyncData;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\XeroSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class XeroSyncController extends Controller
{
    public function index()
    {
        Gate::authorize('updateAny', Integration::class);
        $syncs = XeroSync::query()->forCurrentDealer()->with('attempts')->latest()->paginate(25);
        $syncs->through(fn (XeroSync $sync) => XeroSyncData::forShow($sync));

        return Inertia::render('App/Xero/Index', ['syncs' => $syncs]);
    }

    public function send(Request $request, string $type, int $id, SyncXeroRecord $service)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['lines' => ['sometimes', 'array', 'max:500'], 'lines.*.account' => ['nullable', 'string', 'max:50'], 'lines.*.tax_type' => ['nullable', 'string', 'max:50']]);
        $sync = $service->send($type, $id, $request->user(), $data['lines'] ?? []);

        return response()->json(XeroSyncData::forShow($sync->load('attempts')));
    }

    public function inspect(Request $request, int $sync, SyncXeroRecord $service)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['remote_id' => ['nullable', 'uuid']]);
        $record = XeroSync::query()->forCurrentDealer()->findOrFail($sync);

        return response()->json(XeroSyncData::forShow($service->inspect($record, $request->user(), $data['remote_id'] ?? null)->load('attempts')));
    }

    public function catalogue(Request $request, XeroAccountingClient $client)
    {
        Gate::authorize('updateAny', Integration::class);
        $catalogue = $client->catalogue($request->user()->dealer_id);

        return response()->json(['accounts' => collect($catalogue['accounts'])->map(fn ($row) => ['code' => $row['Code'] ?? '', 'name' => $row['Name'] ?? '', 'id' => $row['AccountID'], 'type' => $row['Type'] ?? ''])->values(),
            'rates' => collect($catalogue['rates'])->map(fn ($row) => ['code' => $row['TaxType'], 'name' => $row['Name'], 'rate' => (string) ($row['EffectiveRate'] ?? $row['DisplayTaxRate'] ?? 0)])->values()]);
    }

    public function contacts(Request $request, XeroAccountingClient $client)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']]);
        $tenant = $client->connection($request->user()->dealer_id)['tenant_id'];
        $response = $client->send($request->user()->dealer_id, $tenant, 'GET', 'Contacts', ['searchTerm' => $data['search'], 'page' => 1, 'pageSize' => 100])->throw();

        return response()->json(['contacts' => collect($response->json('Contacts') ?? [])->where('ContactStatus', 'ACTIVE')
            ->map(fn ($row) => ['id' => $row['ContactID'], 'name' => $row['Name'], 'email' => $row['EmailAddress'] ?? ''])->values()]);
    }

    public function linkContact(Request $request, int $contact, XeroAccountingClient $client)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['xero_id' => ['required', 'uuid']]);
        $contact = Contact::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($contact);
        $tenant = $client->connection($request->user()->dealer_id)['tenant_id'];
        $response = $client->send($request->user()->dealer_id, $tenant, 'GET', 'Contacts/'.$data['xero_id']);
        $remote = $response->successful() ? $response->json('Contacts.0') : null;
        if (! is_array($remote) || ($remote['ContactID'] ?? '') !== $data['xero_id'] || ($remote['ContactStatus'] ?? '') !== 'ACTIVE') {
            throw ValidationException::withMessages(['xero_id' => 'Select an active contact from this Xero organisation.']);
        }
        DB::transaction(function () use ($contact, $data, $tenant): void {
            Dealer::query()->whereKey($contact->dealer_id)->lockForUpdate()->firstOrFail();
            if ((app(DealerIntegrationSettings::class)->xeroConnection($contact->dealer_id)['tenant_id'] ?? null) !== $tenant) {
                throw ValidationException::withMessages(['xero_id' => 'The Xero organisation changed. Search and select the contact again.']);
            }
            $contact->update(['xero_id' => $data['xero_id']]);
        });

        return response()->json(['id' => $data['xero_id'], 'name' => $remote['Name']]);
    }
}
