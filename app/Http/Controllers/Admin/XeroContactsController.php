<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\ImportXeroContacts;
use App\Integrations\SyncXeroContact;
use App\Integrations\XeroAccountingClient;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\XeroSync;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

final class XeroContactsController extends Controller
{
    public function index(Request $request, int $dealer, DealerIntegrationSettings $settings, XeroAccountingClient $accounting)
    {
        abort_unless($request->user('admin')?->hasAdminPermission('dealers.manage'), 403);
        $dealer = Dealer::query()->findOrFail($dealer);
        $connectionError = $accounting->verifyConnection($dealer->id);
        $xero = $settings->forDealer($dealer->id)['xero'];

        return Inertia::render('Admin/Xero/Contacts', ['dealer' => ['id' => $dealer->id, 'name' => $dealer->name],
            'connected' => $xero['connected'],
            'organisation' => $xero['organisation_name'] ?? $xero['tenant_reference'],
            'connection_error' => $connectionError,
            'total' => Contact::query()->forDealer($dealer->id)->whereIn('status', ['active', 'contact'])->count(),
            'syncs' => XeroSync::query()->forDealer($dealer->id)->where('entity_type', 'contact')->latest()->limit(50)
                ->get(['entity_id', 'status', 'remote_number', 'error', 'checked_at'])]);
    }

    public function run(Request $request, int $dealer, SyncXeroContact $service)
    {
        abort_unless($request->user('admin')?->hasAdminPermission('dealers.manage'), 403);
        Dealer::query()->findOrFail($dealer);
        $data = $request->validate(['after_id' => ['sometimes', 'integer', 'min:0'], 'last_id' => ['nullable', 'integer', 'min:0']]);
        $query = Contact::query()->forDealer($dealer)->whereIn('status', ['active', 'contact']);
        $last = $data['last_id'] ?? ((clone $query)->max('id') ?? 0);
        $contacts = $query->where('id', '>', $data['after_id'] ?? 0)->where('id', '<=', $last)->orderBy('id')->limit(5)->get();
        $results = [];
        foreach ($contacts as $contact) {
            try {
                $sync = $service->send($contact, (int) $request->user('admin')->id);
                $results[] = ['id' => $contact->id, 'status' => $sync->status, 'error' => $sync->error];
            } catch (Throwable $exception) {
                $results[] = ['id' => $contact->id, 'status' => 'failed', 'error' => $exception instanceof ValidationException
                    ? collect($exception->errors())->flatten()->implode(' ') : 'Unable to synchronise this contact. Review its Xero link.'];
            }
        }
        $after = $contacts->last()?->id ?? ($data['after_id'] ?? 0);

        return response()->json(['results' => $results, 'after_id' => $after, 'last_id' => $last,
            'has_more' => Contact::query()->forDealer($dealer)->whereIn('status', ['active', 'contact'])->where('id', '>', $after)->where('id', '<=', $last)->exists()]);
    }

    public function import(Request $request, int $dealer, ImportXeroContacts $service)
    {
        abort_unless($request->user('admin')?->hasAdminPermission('dealers.manage'), 403);
        Dealer::query()->findOrFail($dealer);
        $data = $request->validate(['page' => ['required', 'integer', 'min:1', 'max:10000']]);

        return response()->json($service->page($dealer, $data['page']));
    }
}
