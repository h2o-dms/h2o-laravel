<?php

namespace App\Http\Controllers\App;

use App\Models\DealerPushSubscription;
use App\Tenancy\DealerContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BrowserPushController
{
    public function show(Request $request, DealerContext $dealer): JsonResponse
    {
        $data = $request->validate(['endpoint_hash' => 'nullable|regex:/^[a-f0-9]{64}$/']);
        $topics = isset($data['endpoint_hash'])
            ? DealerPushSubscription::query()->where('dealer_id', $dealer->id())
                ->where('user_id', $request->user()->id)->where('endpoint_hash', $data['endpoint_hash'])->first()?->topics ?? []
            : [];

        return response()->json([
            'public_key' => config('services.browser_push.private_key') ? config('services.browser_push.public_key') : null,
            'topics' => $topics,
        ]);
    }

    public function store(Request $request, DealerContext $dealer): JsonResponse
    {
        abort_unless(config('services.browser_push.public_key') && config('services.browser_push.private_key'), 503);
        $data = $request->validate([
            'endpoint' => 'required|url:https|max:2048',
            'keys.p256dh' => 'required|regex:/^[A-Za-z0-9_-]{87}$/',
            'keys.auth' => 'required|regex:/^[A-Za-z0-9_-]{22}$/',
            'topics' => 'required|array|min:1|max:3',
            'topics.*' => ['required', 'distinct', Rule::in(['leads', 'chat', 'reminders'])],
        ]);

        if (! DealerPushSubscription::acceptsEndpoint($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'This browser push service is not supported.']);
        }

        DealerPushSubscription::query()->upsert([[
            'endpoint_hash' => hash('sha256', $data['endpoint']),
            'dealer_id' => $dealer->id(),
            'user_id' => $request->user()->id,
            'subscription' => Crypt::encryptString(json_encode([
                'endpoint' => $data['endpoint'], 'keys' => $data['keys'],
            ], JSON_THROW_ON_ERROR)),
            'topics' => json_encode($data['topics'], JSON_THROW_ON_ERROR),
        ]], ['endpoint_hash'], ['dealer_id', 'user_id', 'subscription', 'topics']);

        return response()->json(['enabled' => true]);
    }

    public function destroy(Request $request, DealerContext $dealer): JsonResponse
    {
        $data = $request->validate(['endpoint_hash' => 'required|regex:/^[a-f0-9]{64}$/']);
        DealerPushSubscription::query()->where('dealer_id', $dealer->id())
            ->where('user_id', $request->user()->id)->where('endpoint_hash', $data['endpoint_hash'])->delete();

        return response()->json([], 204);
    }
}
