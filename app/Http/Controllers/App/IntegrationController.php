<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\UpdateMotorcheckIntegrationRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Models\Integration;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    public function index(DealerIntegrationSettings $settings, DealerContext $dealerContext): Response
    {
        Gate::authorize('viewAny', Integration::class);

        return Inertia::render('App/Integrations/Index', [
            'integrations' => $settings->forDealer($dealerContext->id()),
        ]);
    }

    public function updateMotorcheck(
        UpdateMotorcheckIntegrationRequest $request,
        DealerIntegrationSettings $settings,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $settings->updateMotorcheck($dealerContext->id(), $request->validated());

        return back()->with('status', 'Motorcheck settings updated.');
    }

    public function disconnectXero(
        DealerIntegrationSettings $settings,
        DealerContext $dealerContext,
    ): RedirectResponse {
        Gate::authorize('updateAny', Integration::class);
        $settings->disconnectXero($dealerContext->id());

        return back()->with('status', 'Xero disconnected.');
    }
}
