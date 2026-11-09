<?php

namespace App\Sales;

use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleSaleCreditNote;
use App\Sales\Financials\DecimalMoney;
use App\Vehicles\VehicleStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CancelVehicleSale
{
    public function handle(Sale $sale, string $reason, User $actor): Sale
    {
        return DB::transaction(function () use ($sale, $reason, $actor): Sale {
            $sale = Sale::query()
                ->where('dealer_id', $actor->dealer_id)
                ->with(['extra.tradeVehicle.extra', 'financialDocument', 'vehicle'])
                ->lockForUpdate()
                ->findOrFail($sale->getKey());

            if ($sale->demo && Vehicle::query()->forDealer($actor->dealer_id)->where('archive', false)->where('status', '!=', 'deleted')->whereHas('extra', fn ($query) => $query->where('demo_source_id', $sale->vehicle_id))->exists()) {
                throw ValidationException::withMessages(['sale' => 'Reconcile the linked demo stock and its purchase bill before cancelling the original sale.']);
            }
            $isDraft = in_array($sale->status, [
                VehicleSaleStatus::AwaitingInvoice->value,
                VehicleSaleStatus::AwaitingApproval->value,
            ], true);

            if (! $isDraft && ($sale->status !== VehicleSaleStatus::Sold->value || ! $sale->financialDocument)) {
                throw ValidationException::withMessages([
                    'sale' => 'Only an active vehicle sale or an invoiced sold vehicle can be cancelled.',
                ]);
            }

            if (! $isDraft) {
                $invoiceGross = DecimalMoney::cents((string) $sale->financialDocument->gross_total);
                $creditedGross = DecimalMoney::cents((string) VehicleSaleCreditNote::query()
                    ->where('sale_id', $sale->getKey())
                    ->lockForUpdate()
                    ->get(['id', 'gross_total'])
                    ->sum('gross_total'));

                if ($creditedGross !== $invoiceGross) {
                    throw ValidationException::withMessages([
                        'sale' => 'The full invoice balance must be credited before cancelling the sale.',
                    ]);
                }
            }

            $vehicle = Vehicle::query()
                ->where('dealer_id', $actor->dealer_id)
                ->lockForUpdate()
                ->findOrFail($sale->vehicle_id);
            $tradeVehicle = $sale->extra?->trade_vehicle_id
                ? Vehicle::query()
                    ->where('dealer_id', $actor->dealer_id)
                    ->with('extra')
                    ->lockForUpdate()
                    ->findOrFail($sale->extra->trade_vehicle_id)
                : null;

            if ($tradeVehicle && ! in_array($tradeVehicle->status, [
                VehicleStatus::Stock->value,
                VehicleStatus::TradeIn->value,
                VehicleStatus::Archived->value,
            ], true)) {
                throw ValidationException::withMessages([
                    'sale' => 'The trade-in is already part of a later stock or sales workflow and cannot be archived automatically.',
                ]);
            }

            $sale->update([
                'status' => VehicleSaleStatus::Cancelled->value,
                'cancelled_at' => now('UTC'),
                'cancelled_by_user_id' => $actor->getKey(),
                'cancellation_reason' => trim($reason),
            ]);
            Quote::query()->forDealer((int) $actor->dealer_id)
                ->where('converted_type', 'sale')->where('converted_id', $sale->getKey())
                ->update(['converted_type' => null, 'converted_id' => null]);
            $vehicle->update([
                'status' => VehicleStatus::Stock->value,
                'archive' => false,
                'archive_reason' => null,
                'archive_by' => null,
            ]);

            if ($tradeVehicle && $tradeVehicle->status !== VehicleStatus::Archived->value) {
                $tradeVehicle->update([
                    'status' => VehicleStatus::Archived->value,
                    'archive' => true,
                    'archive_reason' => 'Trade-in archived after sale cancellation.',
                    'archive_by' => Str::limit($actor->name.' - '.$actor->getKey(), 100, ''),
                ]);
            }
            $tradeVehicle?->extra?->update(['advertise' => 'no']);

            return $sale->fresh([
                'cancelledBy', 'creditNotes.financialDocument', 'extra.tradeVehicle',
                'financial', 'financialDocument.lines.vehicleSaleCreditNoteLines', 'vehicle',
            ]);
        }, 3);
    }
}
