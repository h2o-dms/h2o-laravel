<?php

namespace App\Reports;

use App\Models\JobCardWorkCategory;
use Illuminate\Support\Facades\DB;

final class ReportRuleCatalog
{
    /** @param array<int, array<string, mixed>> $fields @return array<int, array<string, mixed>> */
    public function decorate(ReportSection $section, int $dealerId, array $fields): array
    {
        $options = $this->options($section, $dealerId);

        return collect($fields)->map(function (array $field) use ($options): array {
            $filterable = filled($field['filter'] ?? null) || ($field['special_rule'] ?? false);
            if (! $filterable) {
                return [...$field, 'filterable' => false, 'rule_input' => null, 'rule_options' => [], 'rule_operators' => []];
            }

            $fieldOptions = $options[$field['key']] ?? [];
            $input = $fieldOptions !== [] ? 'select' : match ($field['type']) {
                'date' => 'date',
                'money', 'number', 'hours', 'percentage' => 'number',
                'boolean' => 'select',
                default => 'text',
            };
            if ($input === 'select' && $fieldOptions === []) {
                $fieldOptions = $this->yesNo();
            }

            return [
                ...$field,
                'filterable' => true,
                'rule_input' => $input,
                'rule_options' => $fieldOptions,
                'rule_operators' => match ($input) {
                    'select' => ['=', '!='],
                    'date', 'number' => ['=', '!=', '<', '<=', '>', '>='],
                    default => ['=', '!=', 'contains', 'not_contains'],
                },
            ];
        })->all();
    }

    /** @return array<string, array<int, array{value:string,label:string}>> */
    private function options(ReportSection $section, int $dealerId): array
    {
        $vehicleTypes = DB::table('vehicle_types')->where('dealer_id', $dealerId)->where('status', 'active')
            ->orderBy('name')->get(['id', 'name', 'type'])->map(fn (object $type): array => [
                'value' => (string) $type->id,
                'label' => $type->name ?: ucfirst((string) $type->type),
            ])->all();
        $salespeople = DB::table('users')->where('dealer_id', $dealerId)->where('status', 'active')
            ->where(function ($query): void {
                $query->whereIn(DB::raw("LOWER(TRIM(COALESCE(type, '')))"), [
                    'sales executive', 'sales manager', 'administrator', 'super administrator',
                ])->orWhereIn(DB::raw("LOWER(TRIM(COALESCE(permissions, '')))"), [
                    'sales executive', 'sales manager', 'administrator', 'super administrator',
                ]);
            })
            ->orderBy('name')->get(['id', 'name'])->map(fn (object $user): array => [
                'value' => (string) $user->id, 'label' => $user->name,
            ])->all();
        $technicians = DB::table('users')->where('dealer_id', $dealerId)->where('status', 'active')
            ->where(function ($query): void {
                $query->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = ?", ['technician'])
                    ->orWhereRaw("LOWER(TRIM(COALESCE(permissions, ''))) = ?", ['technician']);
            })->orderBy('name')->get(['id', 'name'])->map(fn (object $user): array => [
                'value' => (string) $user->id, 'label' => $user->name,
            ])->all();
        $workCategories = DB::table('job_card_work_categories')->where('status', 'active')
            ->whereIn('name', JobCardWorkCategory::CANONICAL_NAMES)
            ->orderBy('id')->get(['id', 'name'])->map(fn (object $category): array => [
                'value' => (string) $category->id, 'label' => $category->name,
            ])->all();
        $pipelines = DB::table('job_card_pipelines')->where('dealer_id', $dealerId)->where('status', 'active')
            ->orderByDesc('is_default')->orderBy('id')->orderBy('name')->pluck('name')->map(fn (string $name): array => [
                'value' => $name, 'label' => $name,
            ])->all();
        $contactStatuses = DB::table('contacts')->where('dealer_id', $dealerId)->whereNotNull('status')
            ->distinct()->orderBy('status')->pluck('status')->map(fn (string $status): array => [
                'value' => $status, 'label' => ucfirst($status),
            ])->all();

        $options = [
            'vehicle_type_id' => $vehicleTypes,
            'salesperson' => $salespeople,
            'technician' => $technicians,
            'work_category' => $workCategories,
            'closed_pipeline' => $workCategories,
            'closed_pipeline_filter' => $workCategories,
            'pipeline' => $pipelines,
            'vehicle_status' => $this->list([
                'stock' => 'Current Stock', 'awaiting invoice' => 'Awaiting Invoice',
                'awaiting approval' => 'Awaiting Approval', 'sold' => 'Sold Stock',
                'tradein' => 'Trade In', 'archived' => 'Archived',
            ]),
            'sale_status' => $this->list(['sold' => 'Sold', 'credited' => 'Credited']),
            'job_status' => $this->list(['active' => 'Active', 'awaiting approval' => 'Awaiting Approval', 'closed' => 'Closed']),
            'job_status_filter' => $this->list(['active' => 'Active', 'awaiting approval' => 'Awaiting Approval', 'closed' => 'Closed']),
            'parts_mode' => $this->list([
                'Current Stock' => 'Current Stock',
                'Job Card Sold Parts - Retail' => 'Job Card Sold Parts - Retail',
                'Job Card Sold Parts - Internal' => 'Job Card Sold Parts - Internal',
                'Counter Parts' => 'Counter Parts',
            ]),
            'service_activity' => $this->list([
                'Did NOT visit in period' => 'Did NOT visit in period',
                'Has visited in period' => 'Has visited in period',
                'Has NOT visited since period' => 'Has NOT visited since period',
            ]),
            'department_filter' => $this->list([
                'sales department' => 'Sales department',
                'service department' => 'Service department',
                'overheads' => 'Overheads',
            ]),
            'price_checker' => $this->list(['green' => 'Green', 'orange' => 'Orange', 'red' => 'Red']),
            'vat_scheme' => $this->list(['standard' => 'Standard', 'margin' => 'Margin', 'exempt' => 'Exempt']),
        ];

        foreach (['ready_for_sale', 'advertised', 'imported', 'trade_in', 'included_in_tax_report'] as $key) {
            $options[$key] = $this->yesNo();
        }
        if (in_array($section, [ReportSection::Contacts, ReportSection::SalesDatabase, ReportSection::AfterSalesDatabase], true)) {
            $options['status'] = $contactStatuses;
        } elseif ($section === ReportSection::Parts) {
            $options['status'] = $this->list(['active' => 'Active', 'archived' => 'Archived']);
        }

        return $options;
    }

    /** @param array<string, string> $values @return array<int, array{value:string,label:string}> */
    private function list(array $values): array
    {
        return collect($values)->map(fn (string $label, string $value): array => compact('value', 'label'))->values()->all();
    }

    /** @return array<int, array{value:string,label:string}> */
    private function yesNo(): array
    {
        return $this->list(['yes' => 'Yes', 'no' => 'No']);
    }
}
