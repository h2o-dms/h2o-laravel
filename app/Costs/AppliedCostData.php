<?php

namespace App\Costs;

use App\Models\AppliedCost;
use Illuminate\Support\Facades\Gate;

final class AppliedCostData
{
    public static function forVehicle(AppliedCost $appliedCost): array
    {
        $sourceUrl = $appliedCost->source_id > 0 ? match ($appliedCost->source_type) {
            'jobcard', 'job_card' => route('app.job-cards.show', $appliedCost->source_id),
            'transaction', 'overhead' => route('app.overheads.show', $appliedCost->source_id),
            default => null,
        } : null;

        return [
            'id' => (int) $appliedCost->getKey(),
            'cost_id' => $appliedCost->cost_id ? (int) $appliedCost->cost_id : null,
            'name' => $appliedCost->cost_name_snapshot
                ?: $appliedCost->cost?->name
                ?: $appliedCost->description_line
                ?: 'Legacy cost',
            'category' => $appliedCost->cost_category_key_snapshot
                ?: $appliedCost->cost?->category_key?->value
                ?: CostCategory::Other->value,
            'category_label' => $appliedCost->cost_category_snapshot
                ?: $appliedCost->cost?->category
                ?: CostCategory::Other->label(),
            'is_internal_warranty' => $appliedCost->is_internal_warranty_snapshot,
            'description' => $appliedCost->description_line,
            'net_amount' => $appliedCost->amount,
            'vat_rate' => $appliedCost->vat_rate,
            'vat_type_id' => $appliedCost->vat_type_id ? (int) $appliedCost->vat_type_id : null,
            'vat_amount' => $appliedCost->vat,
            'gross_amount' => $appliedCost->gross_amount,
            'date_applied' => $appliedCost->date_applied?->toDateString(),
            'vat_type_id' => $appliedCost->vat_type_id ? (int) $appliedCost->vat_type_id : null,
            'applied_by' => $appliedCost->createdBy?->name ?: $appliedCost->applied_by,
            'status' => $appliedCost->status,
            'source_url' => $sourceUrl,
            'can_edit' => Gate::allows('update', $appliedCost),
            'can_reverse' => Gate::allows('reverse', $appliedCost),
        ];
    }

    public static function forForm(AppliedCost $appliedCost): array
    {
        return [
            'id' => (int) $appliedCost->getKey(),
            'cost_id' => $appliedCost->cost_id ? (int) $appliedCost->cost_id : null,
            'description' => $appliedCost->description_line ?? '',
            'net_amount' => $appliedCost->amount,
            'date_applied' => $appliedCost->date_applied?->toDateString(),
        ];
    }
}
