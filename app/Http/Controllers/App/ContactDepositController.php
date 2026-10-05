<?php

namespace App\Http\Controllers\App;

use App\Contacts\RecordContactDeposit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\StoreContactDepositRequest;
use App\Models\Contact;
use Illuminate\Http\RedirectResponse;

final class ContactDepositController extends Controller
{
    public function store(StoreContactDepositRequest $request, int $contact, RecordContactDeposit $recorder): RedirectResponse
    {
        $contact = Contact::query()->forCurrentDealer()->findOrFail($contact);
        $recorder->handle($contact, $request->validated(), $request->user());

        return redirect()->route('app.contacts.show', $contact)->with('status', 'Deposit receipt recorded successfully.');
    }
}
