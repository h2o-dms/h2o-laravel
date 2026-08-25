<?php

namespace App\Http\Controllers\App;

use App\DealerInfo\DealerWorkshopManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\DealerInfo\UpdateDealerWorkshopBreaksRequest;
use App\Http\Requests\DealerInfo\UpdateDealerWorkshopHoursRequest;
use App\Models\Dealer;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class DealerWorkshopController extends Controller
{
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
