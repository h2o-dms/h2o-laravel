<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Integrations\WorkflowXeroExport;
use App\Leads\ConvertLeadToContact;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\PartSale;
use App\Models\Quote;
use App\Quotes\ConvertQuote;
use App\Quotes\CopyQuote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QuoteWorkflowController extends Controller
{
    public function copy(Request $request, int $quote, CopyQuote $copier): RedirectResponse
    {
        $copy = $copier->handle($this->quote($quote), $request->user());

        return redirect()->route('app.quotes.edit', $copy)->with('status', 'New quote version created.');
    }

    public function convert(Request $request, int $quote, ConvertQuote $converter): RedirectResponse
    {
        $quote = $this->quote($quote);
        Gate::authorize('view', $quote);
        $data = $request->validate([
            'type' => ['required', 'in:sale,job,parts'],
            'vehicle_id' => ['required_if:type,sale', 'nullable', 'integer', 'min:1'],
            'vat_type_id' => ['required_if:type,sale', 'nullable', 'integer', 'min:1'],
            'salesperson_id' => ['required_if:type,sale', 'nullable', 'integer', 'min:1'],
            'registration' => ['required_if:type,job', 'nullable', 'string', 'max:255'],
            'trade_in_vehicle_type_id' => ['nullable', 'integer', 'min:1'],
            'trade_in_vat_type_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $target = $converter->handle($quote, $data, $request->user());
        $route = match ($data['type']) {
            'sale' => 'app.vehicle-sales.show', 'job' => 'app.job-cards.show', 'parts' => 'app.part-sales.show',
        };

        $response = redirect()->route($route, $target)->with('status', 'Quote converted successfully.');

        return $target instanceof PartSale
            ? app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $target->financial_document_id)
            : $response;
    }

    public function linkContact(Request $request, int $quote, ConvertLeadToContact $converter): RedirectResponse
    {
        $quote = $this->quote($quote);
        Gate::authorize('update', $quote);
        $data = $request->validate(['contact_id' => ['nullable', 'integer', 'min:1']]);
        DB::transaction(function () use ($quote, $request, $data, $converter): void {
            $lead = Lead::query()->forDealer((int) $request->user()->dealer_id)->lockForUpdate()->findOrFail($quote->lead_id);
            if ($lead->status !== 'active') {
                throw ValidationException::withMessages(['contact_id' => 'Only an open lead can be linked or converted to a contact.']);
            }
            if (empty($data['contact_id'])) {
                $converter->handle($lead);
            } else {
                $contact = Contact::query()->forDealer((int) $request->user()->dealer_id)
                    ->whereIn('status', ['active', 'contact'])->whereIn('type', ['customer', 'both'])->findOrFail($data['contact_id']);
                $lead->update(['customer_id' => $contact->getKey()]);
            }
        });

        return redirect()->route('app.quotes.show', $quote)->with('status', 'Lead linked to the customer contact.');
    }

    public function contactMatches(Request $request, ?int $quote = null): JsonResponse
    {
        $quote ? Gate::authorize('update', $this->quote($quote)) : Gate::authorize('create', Quote::class);
        $search = trim((string) $request->query('search'));
        $contacts = mb_strlen($search) < 2 ? [] : Contact::query()->forCurrentDealer()
            ->whereIn('status', ['active', 'contact'])->whereIn('type', ['customer', 'both'])
            ->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%")->orWhere('phone_number', 'like', "%{$search}%");
            })->orderBy('first_name')->limit(12)->get()->map(fn (Contact $contact): array => [
                'id' => (int) $contact->getKey(), 'name' => trim($contact->name ?: "{$contact->first_name} {$contact->last_name}"),
            ])->all();

        return response()->json(['contacts' => $contacts]);
    }

    private function quote(int $id): Quote
    {
        return Quote::query()->forCurrentDealer()->findOrFail($id);
    }
}
