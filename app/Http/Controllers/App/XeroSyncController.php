<?php

namespace App\Http\Controllers\App;

use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentType;
use App\Http\Controllers\Controller;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\SyncXeroRecord;
use App\Integrations\WorkflowXeroExport;
use App\Integrations\XeroAccountingClient;
use App\Integrations\XeroDocumentPayload;
use App\Integrations\XeroSyncData;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\XeroSync;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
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
        $data = $request->validate(['lines' => ['sometimes', 'array', 'max:500'], 'lines.*.account' => ['nullable', 'string', 'max:50'], 'lines.*.tax_type' => ['nullable', 'string', 'max:50'], 'lines.*.tracking' => ['sometimes', 'array', 'max:2'], 'lines.*.tracking.*' => ['nullable', 'uuid']]);
        $sync = $service->send($type, $id, $request->user(), $data['lines'] ?? []);

        return response()->json(XeroSyncData::forShow($sync->load('attempts')));
    }

    public function sendFromWorkflow(Request $request, string $type, int $id, WorkflowXeroExport $export)
    {
        $actor = $request->user();
        abort_unless($request->integer('user') === (int) $actor->id && $request->integer('dealer') === (int) $actor->dealer_id, 403);
        $export->send($actor, $type, $id, $request->string('tenant')->value());

        return response()->noContent();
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

    public function tracking(Request $request, XeroAccountingClient $client)
    {
        Gate::authorize('updateAny', Integration::class);

        return response()->json(['categories' => $client->tracking((int) $request->user()->dealer_id)]);
    }

    public function pdf(int $sync, XeroAccountingClient $client)
    {
        Gate::authorize('updateAny', Integration::class);
        $record = XeroSync::query()->forCurrentDealer()->where('status', 'synced')->findOrFail($sync);
        abort_unless($record->entity_type === 'document', 404);
        $document = FinancialDocument::query()->forCurrentDealer()->findOrFail($record->entity_id);
        Gate::authorize('view', $document);

        return response($client->pdf((int) $record->dealer_id, $record->tenant_id, $record->endpoint, $record->remote_id), 200,
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="xero-'.$record->id.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function documentPdf(int $document, XeroAccountingClient $client, XeroDocumentPayload $payload)
    {
        Gate::authorize('updateAny', Integration::class);
        $document = FinancialDocument::query()->forCurrentDealer()->where('status', 'posted')->findOrFail($document);
        Gate::authorize('view', $document);
        $sync = XeroSync::query()->forDealer($document->dealer_id)->where('entity_type', 'document')->where('entity_id', $document->id)->first();
        if ($sync) {
            abort_unless($sync->status === 'synced', 422);

            return $this->pdf($sync->id, $client);
        }
        $id = $document->xero_id;
        if (! Str::isUuid($id ?? '')) {
            throw ValidationException::withMessages(['xero' => 'This document has no linked Xero invoice.']);
        }
        abort_unless(in_array($document->document_type, [FinancialDocumentType::Invoice, FinancialDocumentType::CreditNote], true), 404);
        $tenant = $client->connection($document->dealer_id)['tenant_id'];
        $endpoint = $document->document_type === FinancialDocumentType::CreditNote ? 'CreditNotes' : 'Invoices';
        try {
            $response = $client->send($document->dealer_id, $tenant, 'GET', $endpoint.'/'.$id)->throw();
        } catch (ConnectionException|RequestException $exception) {
            throw ValidationException::withMessages(['xero' => 'The linked Xero document could not be verified before downloading.']);
        }
        $remote = $response->successful() ? $response->json($endpoint.'.0') : null;
        $contactId = $payload->documentContactId($document);
        $type = $document->direction === FinancialDocumentDirection::Payable ? 'ACCPAY' : 'ACCREC';
        if ($endpoint === 'CreditNotes') {
            $type .= 'CREDIT';
        }
        if (! is_array($remote) || ($remote[$endpoint === 'CreditNotes' ? 'CreditNoteID' : 'InvoiceID'] ?? '') !== $id || ($remote['Contact']['ContactID'] ?? '') !== $contactId || ($remote['Type'] ?? '') !== $type
            || ($remote['CurrencyCode'] ?? '') !== $document->currency || ($remote['Status'] ?? '') === 'DELETED'
            || abs((float) ($remote['Total'] ?? -1) - (float) $document->gross_total) > 0.005) {
            throw ValidationException::withMessages(['xero' => 'The linked Xero document does not match this contact, currency and total. Verify its organisation and link before downloading.']);
        }

        return response($client->pdf($document->dealer_id, $tenant, $endpoint, $id), 200,
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="xero-document-'.$document->id.'.pdf"', 'Cache-Control' => 'private, no-store']);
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
            XeroSync::query()->forDealer($contact->dealer_id)->where('entity_type', 'contact')->where('entity_id', $contact->id)->where('tenant_id', $tenant)
                ->update(['status' => 'synced', 'remote_id' => $data['xero_id'], 'error' => null, 'checked_at' => now('UTC')]);
        });

        return response()->json(['id' => $data['xero_id'], 'name' => $remote['Name']]);
    }
}
