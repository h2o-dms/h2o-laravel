<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\Vehicle;
use App\StockChecks\ReconcileStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class StockCheckController extends Controller
{
    public function index()
    {
        Gate::authorize('updateAny', Integration::class);

        return Inertia::render('App/StockChecks/Index');
    }

    public function reconcile(Request $request, ReconcileStock $service)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['files' => ['required', 'array', 'min:1', 'max:10'], 'files.*.file' => ['required', 'file', 'extensions:csv', 'max:2048'],
            'files.*.lender' => ['required', 'string', 'max:255'], 'files.*.aliases' => ['nullable', 'string', 'max:1000']]);
        $result = $service->handle((int) $request->user()->dealer_id, $data['files']);
        $token = (string) Str::uuid();
        Cache::put($this->cacheKey($request, $token), $result, now()->addHour());

        return response()->json([...$result, 'token' => $token]);
    }

    public function apply(Request $request)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['token' => ['required', 'uuid'], 'vehicle_ids' => ['required', 'array', 'min:1', 'max:50000'], 'vehicle_ids.*' => ['required', 'integer', 'distinct']]);
        $key = $this->cacheKey($request, $data['token']);
        $result = Cache::get($key);
        if (! $result) {
            throw ValidationException::withMessages(['token' => 'This preview expired or was already applied. Reconcile again.']);
        }
        $rows = collect($result['rows'])->whereIn('vehicle_id', $data['vehicle_ids'])->keyBy('vehicle_id');
        if ($rows->count() !== count($data['vehicle_ids']) || $rows->contains(fn ($row) => ! $row['can_apply'])) {
            throw ValidationException::withMessages(['vehicle_ids' => 'Select only unambiguous matched vehicles with a CSV balance.']);
        }
        DB::transaction(function () use ($request, $rows): void {
            Dealer::query()->whereKey($request->user()->dealer_id)->lockForUpdate()->firstOrFail();
            foreach ($rows as $id => $row) {
                $vehicle = Vehicle::query()->forDealer((int) $request->user()->dealer_id)->with('extra')->lockForUpdate()->find($id);
                if (! $vehicle || $vehicle->status !== $row['vehicle_status'] || ReconcileStock::chassis($vehicle->chassis) !== $row['chassis']
                    || $vehicle->category_id !== $row['category_id'] || $vehicle->extra?->stocking_balance !== $row['current_balance']) {
                    throw ValidationException::withMessages(['token' => 'Stock changed after this preview. Reconcile again before updating balances.']);
                }
                $vehicle->extra()->updateOrCreate(['id' => $vehicle->id], ['stocking_balance' => $row['balance']]);
            }
        });
        Cache::forget($key);

        return response()->json(['updated' => $rows->count()]);
    }

    private function cacheKey(Request $request, string $token): string
    {
        return 'stock-check:'.$request->user()->dealer_id.':'.$request->user()->id.':'.$token;
    }
}
