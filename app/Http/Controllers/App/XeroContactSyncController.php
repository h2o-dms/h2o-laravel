<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\SyncXeroContact;
use App\Integrations\XeroSyncData;
use App\Models\Contact;
use App\Models\Integration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class XeroContactSyncController extends Controller
{
    public function settings(Request $request, DealerIntegrationSettings $settings)
    {
        Gate::authorize('updateAny', Integration::class);

        return response()->json(['enabled' => $settings->syncContactsOnSave((int) $request->user()->dealer_id)]);
    }

    public function update(Request $request, DealerIntegrationSettings $settings)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $settings->updateContactSync((int) $request->user()->dealer_id, $data['enabled']);

        return response()->json(['enabled' => $data['enabled']]);
    }

    public function send(Request $request, int $contact, SyncXeroContact $service)
    {
        Gate::authorize('updateAny', Integration::class);
        $contact = Contact::query()->forCurrentDealer()->findOrFail($contact);
        Gate::authorize('update', $contact);

        return response()->json(XeroSyncData::forShow($service->send($contact, (int) $request->user()->id)->load('attempts')));
    }
}
