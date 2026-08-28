<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\UpdateImapIntegrationRequest;
use App\Http\Requests\Integrations\UpdateMotorcheckIntegrationRequest;
use App\Http\Requests\Integrations\UpdateXeroIntegrationRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\XeroOAuthClient;
use App\Leads\InboundEmail\LeadMailboxClient;
use App\Models\Integration;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class IntegrationController extends Controller
{
    public function index(
        DealerIntegrationSettings $settings,
        XeroOAuthClient $xero,
        DealerContext $dealerContext,
    ): Response {
        Gate::authorize('viewAny', Integration::class);

        $integrations = $settings->forDealer($dealerContext->id());
        $integrations['xero']['oauth_configured'] = $xero->configured();
        $integrations['xero']['callback_url'] = $xero->redirectUri();

        return Inertia::render('App/Integrations/Index', [
            'integrations' => $integrations,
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

    public function updateImap(
        UpdateImapIntegrationRequest $request,
        DealerIntegrationSettings $settings,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $settings->updateImap($dealerContext->id(), $request->validated());

        return back()->with('status', 'Lead email inbox settings updated.');
    }

    public function testImap(
        Request $request,
        DealerIntegrationSettings $settings,
        LeadMailboxClient $mailbox,
        DealerContext $dealerContext,
    ): RedirectResponse {
        Gate::authorize('updateAny', Integration::class);
        $account = $settings->imapAccount($dealerContext->id());

        if (! $account) {
            return back()->with('error', 'Save a complete, active IMAP configuration before testing it.');
        }

        try {
            $mailbox->test($account);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'H2O could not connect to this inbox. Check the host, port and credentials.');
        }

        return back()->with('status', 'IMAP connection successful.');
    }

    public function disconnectXero(
        DealerIntegrationSettings $settings,
        DealerContext $dealerContext,
    ): RedirectResponse {
        Gate::authorize('updateAny', Integration::class);
        $settings->disconnectXero($dealerContext->id());

        return back()->with('status', 'Xero disconnected.');
    }

    public function updateXero(
        UpdateXeroIntegrationRequest $request,
        DealerIntegrationSettings $settings,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $settings->updateXeroAccountCodes(
            $dealerContext->id(),
            $request->validated('account_codes'),
        );

        return back()->with('status', 'Xero account codes updated.');
    }

    public function connectXero(
        Request $request,
        XeroOAuthClient $xero,
        DealerContext $dealerContext,
    ): RedirectResponse {
        Gate::authorize('updateAny', Integration::class);

        if (! $xero->configured()) {
            return back()->with('error', 'Xero OAuth credentials are not configured.');
        }

        $state = Str::random(64);
        $request->session()->put('xero.oauth', [
            'state' => $state,
            'dealer_id' => $dealerContext->id(),
            'expires_at' => now()->addMinutes(10)->getTimestamp(),
        ]);

        return redirect()->away($xero->authorizationUrl($state));
    }

    public function xeroCallback(
        Request $request,
        XeroOAuthClient $xero,
        DealerIntegrationSettings $settings,
        DealerContext $dealerContext,
    ): RedirectResponse {
        Gate::authorize('updateAny', Integration::class);
        $oauth = $request->session()->pull('xero.oauth');
        $state = $request->string('state')->value();

        if (! is_array($oauth)
            || (int) ($oauth['dealer_id'] ?? 0) !== $dealerContext->id()
            || (int) ($oauth['expires_at'] ?? 0) < now()->getTimestamp()
            || ! is_string($oauth['state'] ?? null)
            || ! hash_equals($oauth['state'], $state)) {
            return redirect()->route('app.integrations.index')
                ->with('error', 'The Xero connection request expired or was invalid. Please try again.');
        }

        if ($request->filled('error')) {
            return redirect()->route('app.integrations.index')
                ->with('error', 'Xero connection was cancelled.');
        }

        $code = $request->string('code')->value();

        if ($code === '') {
            return redirect()->route('app.integrations.index')
                ->with('error', 'Xero did not return an authorization code.');
        }

        try {
            $connection = $xero->exchangeAuthorizationCode($code);
            $settings->connectXero(
                $dealerContext->id(),
                $connection['tenant_id'],
                $connection['refresh_token'],
            );
        } catch (Throwable) {
            return redirect()->route('app.integrations.index')
                ->with('error', 'H2O could not complete the Xero connection. Please try again.');
        }

        return redirect()->route('app.integrations.index')
            ->with('status', 'Xero connected successfully.');
    }
}
