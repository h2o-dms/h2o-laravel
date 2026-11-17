<?php

namespace App\Http\Controllers\App;

use App\Contacts\ContactData;
use App\Contacts\MergeContacts;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Link;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ContactWorkspaceController extends Controller
{
    public function merge(Request $request, int $contact, MergeContacts $merge)
    {
        $data = $request->validate(['target_id' => ['required', 'integer', 'min:1']]);
        $target = $merge->handle($contact, $data['target_id'], $request->user());

        return redirect()->route('app.contacts.show', $target)->with('status', 'Contacts merged. Document snapshots were preserved.');
    }

    public function matches(Request $request)
    {
        Gate::authorize('viewAny', Contact::class);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        $term = preg_replace('/\s+/u', ' ', trim($data['search'] ?? '')) ?? '';
        if ($term === '') {
            return response()->json([]);
        }

        return Contact::query()->forCurrentDealer()->where('status', 'active')
            ->where(function ($query) use ($term): void {
                $search = '%'.$term.'%';
                $query->where('name', 'like', $search)->orWhere('email', 'like', $search)->orWhere('address', 'like', $search)
                    ->orWhere('phone_number', 'like', $search)->orWhere('mobile', 'like', $search)
                    ->orWhere(function ($query) use ($term): void {
                        foreach (explode(' ', $term) as $word) {
                            $query->where(fn ($query) => $query->where('first_name', 'like', '%'.$word.'%')->orWhere('last_name', 'like', '%'.$word.'%'));
                        }
                    });
            })->orderBy('first_name')->limit(10)->get()->map(fn (Contact $contact) => [
                'id' => $contact->id,
                'label' => ContactData::forIndex($contact)['display_name'].' · '.$contact->email,
                'xero_id' => $contact->xero_id,
            ]);
    }

    public function note(Request $request, int $contact)
    {
        $contact = $this->editable($contact);
        $data = $request->validate(['content' => ['required', 'string', 'max:10000']]);
        $contact->notes()->create([
            ...$data, 'dealer_id' => $contact->dealer_id, 'author_user_id' => $request->user()->id, 'author_name' => $request->user()->name,
            'type' => 'general', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('status', 'Note added.');
    }

    public function vehicles(int $contact)
    {
        Gate::authorize('create', JobCard::class);
        $contact = Contact::query()->forCurrentDealer()->where('status', 'active')->findOrFail($contact);
        Gate::authorize('view', $contact);

        return $contact->links()->where('dealer_id', $contact->dealer_id)->where('status', 'active')
            ->with(['vehicle' => fn ($query) => $query->forDealer($contact->dealer_id)->where('status', '!=', 'deleted')->with('extra')])
            ->orderByDesc('saved')->limit(100)->get()->map(fn (Link $link) => [
                'id' => $link->vehicle?->id, 'link_id' => $link->id, 'registration' => $link->registration,
                'is_stock_vehicle' => $link->vehicle?->isCurrentStock() ?? false,
                'make' => $link->make ?: $link->vehicle?->make_name, 'model' => $link->model ?: $link->vehicle?->model_name,
                'trim' => $link->trim ?: $link->vehicle?->trim, 'vin' => $link->vin ?: $link->vehicle?->chassis,
                'engine' => $link->vehicle?->extra?->engine, 'fuel' => $link->vehicle?->extra?->fuel,
                'date_first_reg' => $link->vehicle?->extra?->first_reg?->toDateString(), 'previous_registration' => $link->previous_registration,
            ]);
    }

    public function deleteNote(int $contact, int $note)
    {
        $contact = $this->editable($contact);
        $contact->notes()->where('dealer_id', $contact->dealer_id)->where('status', 'active')->findOrFail($note)->update(['status' => 'deleted', 'updated_at' => now()]);

        return back()->with('status', 'Note removed.');
    }

    public function link(Request $request, int $contact)
    {
        $data = $request->validate([
            'registration' => ['required', 'string', 'max:50'], 'make' => ['nullable', 'string', 'max:100'], 'model' => ['nullable', 'string', 'max:100'],
            'trim' => ['nullable', 'string', 'max:100'], 'vin' => ['nullable', 'string', 'max:100'], 'previous_registration' => ['nullable', 'string', 'max:50'],
            'reassign' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($data, $contact, $request): void {
            Dealer::query()->whereKey($request->user()->dealer_id)->lockForUpdate()->firstOrFail();
            $contact = $this->editable($contact);
            $registration = preg_replace('/[\s-]+/', '', mb_strtoupper($data['registration']));
            $existing = Link::query()->forCurrentDealer()->where('status', 'active')
                ->forRegistration($registration)->lockForUpdate()->get();
            if ($existing->contains(fn (Link $link) => (int) $link->contact_id !== (int) $contact->id) && ! $data['reassign']) {
                throw ValidationException::withMessages(['registration' => 'This registration is linked to another contact. Confirm reassignment to continue.']);
            }
            $existing->each->update(['status' => 'archived']);
            $vehicle = Vehicle::query()->forCurrentDealer()->where('status', '!=', 'deleted')
                ->whereRaw("REPLACE(REPLACE(UPPER(TRIM(registration)), ' ', ''), '-', '') = ?", [$registration])->latest('id')->first();
            Link::query()->create([
                ...collect($data)->except('reassign')->all(), 'registration' => $registration, 'contact_id' => $contact->id,
                'dealer_id' => $contact->dealer_id, 'vehicle_id' => $vehicle?->id, 'saved' => now(), 'status' => 'active',
            ]);
        });

        return back()->with('status', 'Vehicle linked to contact.');
    }

    public function unlink(int $contact, int $link)
    {
        $contact = $this->editable($contact);
        $contact->links()->where('dealer_id', $contact->dealer_id)->where('status', 'active')->findOrFail($link)->update(['status' => 'archived']);

        return back()->with('status', 'Vehicle association archived.');
    }

    private function editable(int $id): Contact
    {
        $contact = Contact::query()->forCurrentDealer()->findOrFail($id);
        Gate::authorize('update', $contact);

        return $contact;
    }
}
