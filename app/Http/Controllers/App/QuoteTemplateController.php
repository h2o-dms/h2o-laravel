<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\StoreQuoteTemplateRequest;
use App\Models\Quote;
use App\Models\QuoteTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class QuoteTemplateController extends Controller
{
    public function store(StoreQuoteTemplateRequest $request): RedirectResponse
    {
        QuoteTemplate::query()->create([
            'dealer_id' => $request->user()->dealer_id,
            'title' => trim($request->string('title')->toString()),
            'status' => 'active',
            'lines' => $request->validated('lines'),
            'created_by_user_id' => $request->user()->getKey(),
            'updated_by_user_id' => $request->user()->getKey(),
        ]);

        return back()->with('status', 'Quote template saved.');
    }

    public function destroy(int $quoteTemplate): RedirectResponse
    {
        Gate::authorize('create', Quote::class);
        $template = QuoteTemplate::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->findOrFail($quoteTemplate);
        $template->update([
            'status' => 'archived',
            'archived_at' => now('UTC'),
            'updated_by_user_id' => request()->user()->getKey(),
        ]);

        return back()->with('status', 'Quote template archived.');
    }
}
