<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leads\StoreLeadNoteRequest;
use App\Leads\LeadStatus;
use App\Models\Lead;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class LeadNoteController extends Controller
{
    public function store(
        StoreLeadNoteRequest $request,
        int $lead,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $lead = $this->findLead($lead);
        Gate::authorize('update', $lead);

        $lead->notes()->create([
            'dealer_id' => $dealerContext->id(),
            'content' => $request->validated('content'),
            'author_user_id' => $request->user()->getKey(),
            'author_name' => $request->user()->name,
            'type' => 'general',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()
            ->route('app.leads.show', $lead)
            ->with('status', 'Note added successfully.');
    }

    public function destroy(int $lead, int $note): RedirectResponse
    {
        $lead = $this->findLead($lead);
        Gate::authorize('update', $lead);

        $lead->notes()
            ->where('status', 'active')
            ->findOrFail($note)
            ->update([
                'status' => 'deleted',
                'updated_at' => now(),
            ]);

        return redirect()
            ->route('app.leads.show', $lead)
            ->with('status', 'Note removed successfully.');
    }

    private function findLead(int $lead): Lead
    {
        return Lead::query()
            ->forCurrentDealer()
            ->whereIn('status', array_column(LeadStatus::options(), 'value'))
            ->findOrFail($lead);
    }
}
