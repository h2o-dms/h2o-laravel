<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\UpdateImapIntegrationRequest;
use App\Http\Requests\Integrations\UpdateMotorcheckIntegrationRequest;
use App\Http\Requests\Integrations\UpdateXeroIntegrationRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\Sendmode;
use App\Integrations\XeroAccountCodes;
use App\Integrations\XeroAccountingClient;
use App\Integrations\XeroOAuthClient;
use App\Leads\InboundEmail\LeadMailboxClient;
use App\Models\Integration;
use App\Tenancy\DealerContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class IntegrationController extends Controller
{
    public function index(
        Request $request,
        DealerIntegrationSettings $settings,
        XeroAccountingClient $accounting,
        XeroOAuthClient $xero,
        DealerContext $dealerContext,
    ): Response {
        Gate::authorize('viewAny', Integration::class);

        $dealerId = $dealerContext->id();
        $pending = $request->session()->get('xero.pending');
        $selecting = $this->matchesXeroSession($pending, $request, $dealerId);
        $connectionError = $selecting ? null : $accounting->verifyConnection($dealerId);

        $integrations = $settings->forDealer($dealerId);
        $integrations['xero']['oauth_configured'] = $xero->configured();
        $integrations['xero']['callback_url'] = $xero->redirectUri();
        $integrations['xero']['connection_error'] = $connectionError;
        $integrations['xero']['organisations'] = $selecting ? $pending['organisations'] : [];
        $integrations['xero']['select_organisation_url'] = route('app.integrations.xero.select-organisation');

        return Inertia::render('App/Integrations/Index', [
            'integrations' => $integrations,
        ]);
    }

    public function sms(Request $request, Sendmode $sms, DealerIntegrationSettings $settings): Response
    {
        Gate::authorize('updateAny', Integration::class);
        $dealer = $request->user()->dealer_id;

        return Inertia::render('App/Integrations/Sms', [
            'has_key' => filled($settings->sendmodeKey($dealer)), 'senders' => $sms->senders($dealer),
        ]);
    }

    public function updateSms(Request $request, DealerIntegrationSettings $settings): RedirectResponse
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'max:500', 'regex:/^[^[:space:]]+$/D'],
            'senders' => ['present', 'array', 'max:50'],
            'senders.*' => ['array:label,value'],
            'senders.*.label' => ['required', 'string', 'max:100'],
            'senders.*.value' => ['required', 'string', 'max:15', 'distinct:ignore_case', 'regex:/^[A-Za-z0-9+ _-]+$/D'],
        ]);
        $dealer = $request->user()->dealer_id;
        DB::transaction(function () use ($data, $dealer, $settings): void {
            DB::table('dealers')->where('id', $dealer)->lockForUpdate()->first();
            DB::table('sms_senders')->where('dealer_id', $dealer)->delete();
            DB::table('sms_senders')->insert(array_map(fn ($row) => $row + ['dealer_id' => $dealer], $data['senders']));
            if (filled($data['api_key'] ?? null)) {
                $settings->updateSendmodeKey($dealer, $data['api_key']);
            }
        });

        return back()->with('status', 'Sendmode settings saved.');
    }

    public function smsBalance(Request $request, Sendmode $sms): JsonResponse
    {
        Gate::authorize('updateAny', Integration::class);

        try {
            return response()->json(['balance' => $sms->balance($request->user()->dealer_id)]);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['sms' => $exception->getMessage()]);
        }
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
        Request $request,
        XeroAccountingClient $accounting,
        DealerContext $dealerContext,
    ): RedirectResponse {
        Gate::authorize('updateAny', Integration::class);
        $request->session()->forget(['xero.oauth', 'xero.pending']);
        try {
            $removed = $accounting->disconnect($dealerContext->id());
        } catch (Throwable) {
            return back()->with('error', 'Could not disconnect the organisation in Xero. Try again.');
        }

        return back()->with('status', $removed
            ? 'Xero disconnected.'
            : 'Local Xero connection removed. If H2O still appears in Xero Connected Apps, remove it there too.');
    }

    public function xeroAccountChoices(XeroAccountingClient $accounting, DealerContext $context): JsonResponse
    {
        Gate::authorize('updateAny', Integration::class);
        $dealerId = $context->id();
        $tenant = $accounting->connection($dealerId)['tenant_id'];

        return response()->json(['tenant' => $tenant, 'choices' => XeroAccountCodes::choices($accounting->accounts($dealerId, $tenant))]);
    }

    public function updateXero(
        UpdateXeroIntegrationRequest $request,
        DealerIntegrationSettings $settings,
        XeroAccountingClient $accounting,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $id = $dealerContext->id();
        $tenant = $accounting->connection($id)['tenant_id'];
        if ($tenant !== $request->validated('tenant')) {
            throw ValidationException::withMessages(['xero' => 'The Xero organisation changed. Refresh accounts.']);
        }
        $choices = XeroAccountCodes::choices($accounting->accounts($id, $tenant));
        $codes = $request->validated('account_codes');
        foreach ($choices as $key => $options) {
            if (($codes[$key] ?? null) === null && (XeroAccountCodes::DEFINITIONS[$key]['optional'] ?? false)) {
                continue;
            }
            if (! in_array($codes[$key], array_column($options, 'code'), true)) {
                throw ValidationException::withMessages(["account_codes.{$key}" => 'Choose an active Xero account of the correct type.']);
            }
        }

        Cache::lock('xero-oauth:'.$id, 90)->block(5, function () use ($accounting, $id, $tenant, $settings, $codes): void {
            if ($tenant !== $accounting->connection($id)['tenant_id']) {
                throw ValidationException::withMessages(['xero' => 'The Xero organisation changed. Refresh accounts.']);
            }

            $settings->updateXeroAccountCodes($id, $codes);
        });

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
        $request->session()->forget('xero.pending');
        $request->session()->put('xero.oauth', [
            'state' => $state,
            'dealer_id' => $dealerContext->id(),
            'user_id' => $request->user()->getAuthIdentifier(),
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

        $dealerId = $dealerContext->id();
        if (! $this->matchesXeroSession($oauth, $request, $dealerId) || ! is_string($oauth['state'] ?? null) || ! hash_equals($oauth['state'], $state)) {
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
            $organisations = $connection['organisations'];
            if (count($organisations) > 1) {
                $request->session()->put('xero.pending', [
                    'dealer_id' => $dealerId,
                    'user_id' => $request->user()->getAuthIdentifier(),
                    'expires_at' => now()->addMinutes(10)->getTimestamp(),
                    'organisations' => $organisations,
                    'refresh_token' => Crypt::encryptString($connection['refresh_token']),
                ]);

                return redirect()->route('app.integrations.index');
            }

            $this->saveXeroConnection($settings, $dealerId, $organisations[0], $connection['refresh_token']);
        } catch (Throwable) {
            return redirect()->route('app.integrations.index')
                ->with('error', 'H2O could not complete the Xero connection. Please try again.');
        }

        return redirect()->route('app.integrations.index')
            ->with('status', 'Xero connected successfully.');
    }

    public function selectXeroOrganisation(
        Request $request,
        DealerIntegrationSettings $settings,
        DealerContext $dealerContext,
    ): RedirectResponse {
        Gate::authorize('updateAny', Integration::class);
        $dealerId = $dealerContext->id();
        $pending = $request->session()->get('xero.pending');
        if (! $this->matchesXeroSession($pending, $request, $dealerId)) {
            return redirect()->route('app.integrations.index')
                ->with('error', 'The Xero organisation selection expired or was invalid. Connect to Xero again.');
        }
        $validated = $request->validate([
            'tenant_id' => ['required', 'string', Rule::in(array_column($pending['organisations'], 'id'))],
        ]);
        $organisation = collect($pending['organisations'])->firstWhere('id', '===', $validated['tenant_id']);

        try {
            $this->saveXeroConnection($settings, $dealerId, $organisation, Crypt::decryptString($pending['refresh_token']));
        } catch (Throwable) {
            return redirect()->route('app.integrations.index')
                ->with('error', 'H2O could not save the Xero connection. Please try again.');
        }

        $request->session()->forget('xero.pending');

        return redirect()->route('app.integrations.index')
            ->with('status', 'Xero connected successfully.');
    }

    private function saveXeroConnection(DealerIntegrationSettings $settings, int $dealerId, array $organisation, string $refreshToken): void
    {
        Cache::lock('xero-oauth:'.$dealerId, 90)->block(5, fn () => $settings->connectXero(
            $dealerId, $organisation['id'], $refreshToken, $organisation['name'],
        ));
    }

    private function matchesXeroSession(mixed $state, Request $request, int $dealerId): bool
    {
        return is_array($state)
            && ($state['dealer_id'] ?? null) === $dealerId
            && ($state['user_id'] ?? null) === $request->user()->getAuthIdentifier()
            && ($state['expires_at'] ?? 0) > now()->getTimestamp();
    }
}
