<?php

namespace App\JobCards;

use App\Models\Cost;
use App\Models\JobCardTemplate;
use App\Models\Part;
use Illuminate\Support\Collection;

final class JobCardTemplateData
{
    public static function collection(Collection $templates): Collection
    {
        $ids = ['cost' => [], 'part' => []];
        foreach ($templates as $template) {
            foreach (self::lines($template) as $line) {
                $type = strtolower(trim($line['item_type'] ?? $line['lineType'] ?? 'cost'));
                if (isset($ids[$type])) {
                    $ids[$type][] = (int) ($line['item_id'] ?? $line['lineLink'] ?? 0);
                }
            }
        }
        $items = [];
        foreach ([Cost::class => 'cost', Part::class => 'part'] as $class => $type) {
            if ($ids[$type] === []) {
                continue;
            }
            $query = $class::query()->whereIn('dealer_id', $templates->pluck('dealer_id')->unique())
                ->where('status', 'active')->whereIn('id', array_unique($ids[$type]));
            if ($type === 'part') {
                $query->with('extra');
            }
            foreach ($query->get() as $item) {
                $items[$item->dealer_id.':'.$type.':'.$item->id] = $item;
            }
        }

        return $templates->map(fn ($template) => self::forForm($template, $items));
    }

    public static function forForm(JobCardTemplate $template, ?array $items = null): array
    {
        if ($items === null) {
            return self::collection(collect([$template]))->first();
        }
        $lines = self::lines($template);
        $faults = is_array($template->faults) ? $template->faults : json_decode($template->faults ?: '[]', true);
        $normalised = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            $type = strtolower(trim($line['item_type'] ?? $line['lineType'] ?? 'cost'));
            if (! in_array($type, ['cost', 'part'], true)) {
                continue;
            }
            $id = $line['item_id'] ?? $line['lineLink'] ?? 0;
            $item = $items[$template->dealer_id.':'.$type.':'.$id] ?? null;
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
            'health_check_id' => (int) $template->health_check_id ?: null,
            'faults' => collect(is_array($faults) ? $faults : [])->map(fn ($fault) => is_string($fault) ? $fault : ($fault['description'] ?? $fault['fault'] ?? ''))->filter()->values()->all(),
            'missing_items' => count(is_array($lines) ? $lines : []) - count($normalised)];
    }

    private static function lines(JobCardTemplate $template): array
    {
        $lines = is_array($template->lines) ? $template->lines : json_decode($template->lines ?: '[]', true);

        return is_array($lines) ? $lines : [];
    }
}
