<?php

namespace App\Contacts;

use App\Integrations\XeroSyncData;
use App\Models\ContactDeposit;
use App\Models\Integration;
use App\Models\Sale;
use App\Models\XeroSync;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class SaleDepositData
{
    public static function forShow(Sale $sale): array
    {
        $sale->loadMissing('extra');
        $legacyIds = collect($sale->extra?->deposit_payments ?? [])->map(fn ($payment) => (int) ($payment['deposit_id'] ?? $payment['depositId'] ?? 0))->filter()->unique()->all();
        $query = ContactDeposit::query()->forDealer($sale->dealer_id)->where('status', '!=', 'deleted')->where(function ($query) use ($sale, $legacyIds): void {
            $query->where('sale_id', $sale->id);
            if ($sale->customer_id && $legacyIds) {
                $query->orWhere(fn ($query) => $query->whereNull('sale_id')->where('contact_id', $sale->customer_id)->whereIn('id', $legacyIds));
            }
        });
        $total = (clone $query)->sum('amount');
        $rows = $query->orderByDesc('created')->orderByDesc('id')->paginate(10, ['*'], 'deposits_page');
        $syncs = Gate::allows('updateAny', Integration::class) ? XeroSync::query()->forDealer($sale->dealer_id)->where('entity_type', 'deposit')->whereIn('entity_id', $rows->pluck('id'))->with('attempts')->get()->keyBy('entity_id') : collect();

        return ['deposits' => $rows->through(fn ($receipt) => [
            'id' => $receipt->id, 'amount' => $receipt->amount, 'note' => $receipt->note, 'cost_code' => $receipt->cost_code, 'bank_code' => $receipt->bank_code, 'bank_name' => $receipt->bank_name,
            'user_name' => $receipt->user_name, 'created' => $receipt->created?->toIso8601String(), 'sent' => $receipt->sent?->toIso8601String(), 'xero_status' => $receipt->xero_status,
            'xero_reference' => $receipt->xero_invoice_number ?: $receipt->xero_id, 'xero_sync' => $syncs->has($receipt->id) ? XeroSyncData::forShow($syncs[$receipt->id]) : null,
        ]), 'total' => (string) $total, 'action' => $sale->customer_id && in_array($sale->status, ['awaiting invoice', 'awaiting approval', 'sold'], true) && Gate::allows('create', ContactDeposit::class) ? route('app.vehicle-sales.deposits.store', $sale->id) : null,
            'default_code' => (string) (Integration::query()->forDealer($sale->dealer_id)->where('name', 'intXeroContactDepositsCode')->value('value') ?? ''), 'request_uuid' => (string) Str::uuid()];
    }
}
