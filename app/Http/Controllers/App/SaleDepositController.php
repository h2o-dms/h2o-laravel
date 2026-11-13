<?php

namespace App\Http\Controllers\App;

use App\Contacts\RecordContactDeposit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\StoreContactDepositRequest;
use App\Integrations\WorkflowXeroExport;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SaleDepositController extends Controller
{
    public function store(StoreContactDepositRequest $request, int $sale, RecordContactDeposit $receipts)
    {
        $receipt = DB::transaction(function () use ($request, $sale, $receipts): ContactDeposit {
            Dealer::query()->whereKey($request->user()->dealer_id)->lockForUpdate()->firstOrFail();
            $sale = Sale::query()->forCurrentDealer()->lockForUpdate()->findOrFail($sale);
            Gate::authorize('view', $sale);
            if (! in_array($sale->status, ['awaiting invoice', 'awaiting approval', 'sold'], true) || ! $sale->customer_id) {
                throw ValidationException::withMessages(['amount' => 'Select a customer on an active booking or sale before recording a receipt.']);
            }
            $contact = Contact::query()->forCurrentDealer()->findOrFail($sale->customer_id);
            $receipt = $receipts->handle($contact, [...$request->validated(), 'sale_id' => $sale->id], $request->user());
            $sale->load('extra');
            $payments = $sale->extra?->deposit_payments ?? [];
            if (! collect($payments)->contains(fn ($payment) => (int) ($payment['deposit_id'] ?? 0) === (int) $receipt->id)) {
                $payments[] = ['deposit_id' => $receipt->id, 'payment' => $receipt->amount, 'date' => $receipt->created?->toIso8601String(), 'note' => $receipt->note, 'bank_code' => $receipt->bank_code, 'bank_name' => $receipt->bank_name];
                $sale->extra()->updateOrCreate(['id' => $sale->id], ['deposit_payments' => $payments]);
            }

            return $receipt;
        }, 3);

        $response = back()->with('status', 'Sale deposit receipt recorded.');

        return $request->boolean('send_to_xero') && $request->user()->can('updateAny', Integration::class)
            ? app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'deposit', $receipt->id)
            : $response;
    }
}
