<?php

namespace App\Parts;

use App\Models\Part;
use App\Models\PartInventoryMovement;
use App\Models\User;
use App\Sales\Financials\MoneyBreakdown;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

final class PartInventoryLedger
{
    public function post(
        Part $part,
        PartMovementType $type,
        string $quantity,
        string $idempotencyKey,
        DateTimeInterface $occurredAt,
        ?MoneyBreakdown $unitCost = null,
        ?string $unitCostVatRate = null,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?int $sourceLineId = null,
        ?User $postedBy = null,
        ?string $notes = null,
        string $minimumBalance = '0.000',
    ): PartInventoryMovement {
        return DB::transaction(function () use (
            $part,
            $type,
            $quantity,
            $idempotencyKey,
            $occurredAt,
            $unitCost,
            $unitCostVatRate,
            $sourceType,
            $sourceId,
            $sourceLineId,
            $postedBy,
            $notes,
            $minimumBalance,
        ): PartInventoryMovement {
            $part = Part::query()->lockForUpdate()->findOrFail($part->getKey());

            $existing = PartInventoryMovement::query()
                ->where('dealer_id', $part->dealer_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $quantityValue = DecimalQuantity::thousandths($quantity);

            if ($quantityValue === 0) {
                throw new DomainException('Inventory movements cannot have a zero quantity.');
            }

            $balance = DecimalQuantity::thousandths($part->stock) + $quantityValue;
            $minimum = DecimalQuantity::thousandths($minimumBalance);

            if ($balance < $minimum) {
                throw new DomainException('This inventory movement would exceed the allowed negative stock balance.');
            }

            $now = now('UTC');
            $movement = PartInventoryMovement::query()->create([
                'dealer_id' => $part->dealer_id,
                'part_id' => $part->getKey(),
                'movement_type' => $type,
                'quantity' => DecimalQuantity::decimal($quantityValue),
                'balance_after' => DecimalQuantity::decimal($balance),
                'unit_cost_net' => $unitCost?->net,
                'unit_cost_vat_rate' => $unitCostVatRate,
                'unit_cost_vat' => $unitCost?->vat,
                'unit_cost_gross' => $unitCost?->gross,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'source_line_id' => $sourceLineId,
                'idempotency_key' => $idempotencyKey,
                'occurred_at' => $occurredAt,
                'posted_by_user_id' => $postedBy?->getKey(),
                'notes' => $notes,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $partAttributes = ['stock' => DecimalQuantity::decimal($balance)];

            if ($type === PartMovementType::SupplierReceipt) {
                $partAttributes['last_bought'] = $occurredAt;
            }

            if (in_array($type, [PartMovementType::RetailSale, PartMovementType::JobCardConsumption], true)) {
                $partAttributes['last_sold'] = $occurredAt;
            }

            $part->update($partAttributes);
            app(PartStockValuation::class)->record($part, $now);

            return $movement;
        }, 3);
    }
}
