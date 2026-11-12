<?php

namespace App\Http\Controllers\App;

use App\DealerInfo\DealerWorkshopManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\DealerInfo\UpdateDealerWorkshopBreaksRequest;
use App\Http\Requests\DealerInfo\UpdateDealerWorkshopHoursRequest;
use App\Models\Dealer;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class DealerWorkshopController extends Controller
{
    public function updateLifts(Request $request, DealerContext $dealerContext, DealerWorkshopManager $workshop): RedirectResponse
    {
        $dealer = Dealer::query()->findOrFail($dealerContext->id());
        Gate::authorize('update', $dealer);
        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'lift_count' => ['required', 'integer', 'min:0', 'max:1000'],
            'correct' => ['required', 'boolean'],
        ]);

        $workshop->saveLiftChange($dealer, $data['effective_from'], (int) $data['lift_count'], $request->boolean('correct'), $request->user()->getKey());

        return back()->with('status', 'Workshop lift history updated successfully.');
    }

    public function updateHours(
        UpdateDealerWorkshopHoursRequest $request,
        DealerContext $dealerContext,
        DealerWorkshopManager $workshop,
    ): RedirectResponse {
        $dealer = Dealer::query()->findOrFail($dealerContext->id());
        Gate::authorize('update', $dealer);
        $data = $request->validated();

        $workshop->replaceWeek($dealer, $data['week_start'], $data['hours'], $request->boolean('carry_over'));

        return back()->with('status', 'Workshop opening hours updated successfully.');
    }

    public function updateBreaks(
        UpdateDealerWorkshopBreaksRequest $request,
        DealerContext $dealerContext,
        DealerWorkshopManager $workshop,
    ): RedirectResponse {
        $dealer = Dealer::query()->findOrFail($dealerContext->id());
        Gate::authorize('update', $dealer);

        $workshop->replaceBreaks($dealer, $request->validated('breaks'));

        return back()->with('status', 'Technician break times updated successfully.');
    }
}
