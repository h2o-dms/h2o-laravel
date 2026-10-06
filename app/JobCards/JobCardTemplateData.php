<?php

namespace App\JobCards;

use App\Models\Cost;
use App\Models\JobCardTemplate;
use App\Models\Part;

final class JobCardTemplateData
{
    public static function forForm(JobCardTemplate $template): array
    {
        $lines = is_array($template->lines) ? $template->lines : json_decode($template->lines ?: '[]', true);
        $faults = is_array($template->faults) ? $template->faults : json_decode($template->faults ?: '[]', true);
        $normalised = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            $type = strtolower(trim($line['item_type'] ?? $line['lineType'] ?? 'cost'));
            if (! in_array($type, ['cost', 'part'], true)) {
                continue;
            }
            $id = $line['item_id'] ?? $line['lineLink'] ?? 0;
            $class = $type === 'part' ? Part::class : Cost::class;
            $item = $class::query()->forDealer($template->dealer_id)->where('status', 'active')->find($id);
            if (! $item) {
                continue;
            }
            if ($type === 'part') {
                $item->loadMissing('extra');
            }
            $normalised[] = [
                'item_type' => $type, 'item_id' => (int) $id, 'item_code' => $item->code ?: '',
                'description' => $line['description'] ?? $line['lineDesc'] ?? $item->name ?: $item->description,
                'additional_description' => $line['additional_description'] ?? $line['lineAdditionalDesc'] ?? '',
                'quantity' => (string) ($line['quantity'] ?? $line['qty'] ?? $line['lineQTY'] ?? '1'),
                'unit_price_net' => (string) ($line['unit_price_net'] ?? $line['price'] ?? $line['linePrice'] ?? ($type === 'part' ? $item->extra?->price : $item->default_amount) ?? '0'),
                'discount_rate' => (string) ($line['discount_rate'] ?? $line['discount'] ?? $line['lineDiscount'] ?? '0'),
                'vat_type_id' => $line['vat_type_id'] ?? ($type === 'part' ? $item->extra?->service_vat_type_id : $item->sales_vat_type_id),
                'vat_rate' => (string) ($line['vat_rate'] ?? $line['vat'] ?? $line['lineVAT'] ?? '23'),
            ];
        }

        return ['id' => $template->id, 'title' => $template->title, 'status' => $template->status, 'lines' => $normalised,
            'faults' => collect(is_array($faults) ? $faults : [])->map(fn ($fault) => is_string($fault) ? $fault : ($fault['description'] ?? $fault['fault'] ?? ''))->filter()->values()->all(),
            'missing_items' => count(is_array($lines) ? $lines : []) - count($normalised)];
    }
}
