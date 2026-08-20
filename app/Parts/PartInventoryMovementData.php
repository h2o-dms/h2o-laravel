<?php

namespace App\Parts;

use App\Models\PartInventoryMovement;

final class PartInventoryMovementData
{
    public static function make(PartInventoryMovement $movement): array
    {
        return [
            'id' => (int) $movement->getKey(),
            'type' => $movement->movement_type->value,
            'type_label' => $movement->movement_type->label(),
            'quantity' => $movement->quantity,
            'balance_after' => $movement->balance_after,
            'unit_cost_net' => $movement->unit_cost_net,
            'source_type' => $movement->source_type,
            'source_id' => $movement->source_id ? (int) $movement->source_id : null,
            'occurred_at' => $movement->occurred_at?->toIso8601String(),
            'posted_by' => $movement->postedBy?->name,
            'notes' => $movement->notes,
        ];
    }
}
