<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\DealerApiCredential;
use App\Models\Integration;
use App\Tenancy\DealerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class DealerApiSettingsController extends Controller
{
    public function index(DealerContext $context)
    {
        Gate::authorize('viewAny', Integration::class);

        return Inertia::render('App/Integrations/DealerApi', [
            'credential' => DealerApiCredential::query()->where('dealer_id', $context->id())->first(),
            'scopes' => DealerApiCredential::SCOPES,
            'endpoint' => url('/api/v1'), 'legacy_endpoint' => url('/api'),
            'client_ip' => request()->ip(),
            'logs' => DB::table('dealer_api_logs')->where('dealer_id', $context->id())->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function update(Request $request, DealerContext $context)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'], 'allowed_ips' => ['present', 'array', 'min:'.($request->boolean('enabled') ? 1 : 0), 'max:30'],
            'allowed_ips.*' => ['required', 'ip', 'distinct'], 'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', Rule::in(DealerApiCredential::SCOPES), 'distinct'],
        ]);
        DealerApiCredential::query()->updateOrCreate(['dealer_id' => $context->id()], $data);

        return back()->with('status', 'API settings saved. Generate a key before connecting your client.');
    }

    public function lovable(Request $request, DealerContext $context)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['action' => ['required', Rule::in(['generate', 'revoke'])]]);
        $token = $data['action'] === 'generate' ? 'lv_'.bin2hex(random_bytes(32)) : null;
        DB::transaction(function () use ($context, $token): void {
            $credential = DealerApiCredential::query()->firstOrCreate(['dealer_id' => $context->id()], [
                'enabled' => false, 'allowed_ips' => [], 'scopes' => ['vehicles', 'models', 'vat', 'stocklists'], 'token_version' => (string) Str::uuid(),
            ]);
            $credential->update(['lovable_token_hash' => $token ? hash('sha256', $token) : null,
                'lovable_token_suffix' => $token ? substr($token, -8) : null, 'lovable_token_version' => (string) Str::uuid()]);
        });

        return response()->json(['token' => $token])->header('Cache-Control', 'no-store');
    }

    public function rotate(DealerContext $context)
    {
        Gate::authorize('updateAny', Integration::class);
        $token = 'h2o_'.Str::random(64);
        DealerApiCredential::query()->where('dealer_id', $context->id())->firstOrFail()->update([
            'token_hash' => hash('sha256', $token), 'token_suffix' => substr($token, -8), 'token_version' => (string) Str::uuid(),
        ]);

        return response()->json(['token' => $token])->header('Cache-Control', 'no-store');
    }
}
