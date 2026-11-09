<?php

namespace App\Http\Middleware;

use App\Models\Dealer;
use App\Models\DealerApiCredential;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateDealerApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $ipKey = 'dealer-api-ip:'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($ipKey, 120)) {
            return response()->json(['message' => 'Too many requests.'], 429);
        }
        RateLimiter::hit($ipKey, 60);
        $token = $request->bearerToken();
        if ($request->routeIs('dealer-api.legacy')) {
            $token ??= $request->input('credentials.secret');
        }
        abort_unless(is_string($token) && strlen($token) >= 40 && strlen($token) <= 200, 401, 'Invalid API credentials.');
        $lovable = preg_match('/^lv_[a-f0-9]{64}$/D', $token) === 1;
        $credential = DealerApiCredential::query()->where($lovable ? 'lovable_token_hash' : 'token_hash', hash('sha256', $token))->first();
        abort_unless($credential && ($lovable || $credential->enabled), 401, 'Invalid API credentials.');
        abort_unless($lovable || in_array($request->ip(), $credential->allowed_ips ?? [], true), 403, 'Client IP is not allowed.');
        if ($lovable) {
            $credential->token_version = $credential->lovable_token_version;
        }
        abort_unless(Dealer::query()->whereKey($credential->dealer_id)->where('status', 'active')->exists(), 403);
        $request->attributes->set('dealer_api', $credential);
        $response = $next($request);
        DB::table('dealer_api_logs')->insert([
            'dealer_id' => $credential->dealer_id, 'ip' => $request->ip(),
            'resource' => $request->routeIs('dealer-api.legacy') ? 'legacy' : (string) $request->route('resource'),
            'status' => $response->getStatusCode(), 'created_at' => now('UTC'),
        ]);

        return $response;
    }
}
