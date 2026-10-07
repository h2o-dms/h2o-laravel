<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\Vehicle;
use App\StockChecks\ReconcileStock;
use App\StockChecks\StockCheckReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class StockCheckController extends Controller
{
    public function index(Request $request, ReconcileStock $service)
    {
        Gate::authorize('updateAny', Integration::class);

        return Inertia::render('App/StockChecks/Index', ['inventory' => $service->inventory((int) $request->user()->dealer_id)]);
    }

    public function reconcile(Request $request, ReconcileStock $service)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['files' => ['required', 'array', 'min:1', 'max:10'], 'files.*.file' => ['required', 'file', 'extensions:csv,xls,xlsx', 'max:2048'],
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
        if (! $result || ($result['applied'] ?? false)) {
            throw ValidationException::withMessages(['token' => 'This preview expired or was already applied. Reconcile again.']);
        }
        $rows = collect($result['rows'])->whereIn('vehicle_id', $data['vehicle_ids'])->keyBy('vehicle_id');
        if ($rows->count() !== count($data['vehicle_ids']) || $rows->contains(fn ($row) => ! $row['can_apply'])) {
            throw ValidationException::withMessages(['vehicle_ids' => 'Select only unambiguous stock vehicles with a lender balance.']);
        }
        $updated = DB::transaction(function () use ($request, $rows): int {
            Dealer::query()->whereKey($request->user()->dealer_id)->lockForUpdate()->firstOrFail();
            $updated = 0;
            foreach ($rows as $id => $row) {
                $vehicle = Vehicle::query()->forDealer((int) $request->user()->dealer_id)->with('extra')->lockForUpdate()->find($id);
                if (! $vehicle || $vehicle->status !== $row['vehicle_status'] || ReconcileStock::chassis($vehicle->chassis) !== $row['chassis']
                    || $vehicle->category_id !== $row['category_id'] || $vehicle->extra?->stocking_balance !== $row['current_balance']) {
                    throw ValidationException::withMessages(['token' => 'Stock changed after this preview. Reconcile again before updating balances.']);
                }
                if ($vehicle->extra?->stocking_balance !== $row['balance']) {
                    $vehicle->extra()->updateOrCreate(['id' => $vehicle->id], ['stocking_balance' => $row['balance']]);
                    $updated++;
                }
            }

            return $updated;
        });
        Cache::put($key, [...$result, 'applied' => true], now()->addHour());

        return response()->json(['updated' => $updated]);
    }

    public function export(Request $request, StockCheckReport $report)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['token' => ['required', 'uuid'], 'format' => ['required', Rule::in(['xlsx', 'pdf'])],
            'flags' => ['required', 'array', 'min:1', 'max:4'], 'flags.*' => ['required', 'distinct', Rule::in(['missing_stock', 'wrong_lender', 'matched', 'no_lender'])]]);
        $result = Cache::get($this->cacheKey($request, $data['token']));
        if (! $result) {
            throw ValidationException::withMessages(['token' => 'This report expired. Reconcile again before exporting.']);
        }
        $rows = array_values(array_filter($result['rows'], fn ($row) => in_array($row['flag'], $data['flags'], true)));

        return $report->download($rows, $data['format']);
    }

    private function cacheKey(Request $request, string $token): string
    {
        return 'stock-check:'.$request->user()->dealer_id.':'.$request->user()->id.':'.$token;
    }
}
