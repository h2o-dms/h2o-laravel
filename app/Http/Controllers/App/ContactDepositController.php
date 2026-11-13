<?php

namespace App\Http\Controllers\App;

use App\Contacts\RecordContactDeposit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\StoreContactDepositRequest;
use App\Integrations\WorkflowXeroExport;
use App\Models\Contact;
use App\Models\Integration;
use Illuminate\Http\RedirectResponse;

final class ContactDepositController extends Controller
{
    public function store(StoreContactDepositRequest $request, int $contact, RecordContactDeposit $recorder): RedirectResponse
    {
        $contact = Contact::query()->forCurrentDealer()->findOrFail($contact);
        $receipt = $recorder->handle($contact, $request->validated(), $request->user());

        $response = redirect()->route('app.contacts.show', $contact)->with('status', 'Deposit receipt recorded successfully.');

        return $request->boolean('send_to_xero') && $request->user()->can('updateAny', Integration::class)
            ? app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'deposit', $receipt->id)
            : $response;
    }
}
