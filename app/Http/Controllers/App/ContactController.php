<?php

namespace App\Http\Controllers\App;

use App\Contacts\ContactData;
use App\Contacts\Queries\ContactIndexQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactIndexRequest;
use App\Models\Contact;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(ContactIndexRequest $request, ContactIndexQuery $query): Response
    {
        $filters = $request->validated();
        $contacts = $query->get($filters);

        $contacts->through(fn (Contact $contact): array => ContactData::forIndex($contact));

        return Inertia::render('App/Contacts/Index', [
            'contacts' => $contacts,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'sort' => $filters['sort'] ?? 'newest',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
        ]);
    }

    public function show(int $contact): Response
    {
        $contact = Contact::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->withCount(['leads', 'sales', 'jobCards', 'partPurchases', 'partSales'])
            ->findOrFail($contact);

        Gate::authorize('view', $contact);

        return Inertia::render('App/Contacts/Show', [
            'contact' => ContactData::forShow($contact),
        ]);
    }
}
