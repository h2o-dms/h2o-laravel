<?php

namespace App\Automations;

use App\Models\Cost;
use App\Models\EmailTemplate;
use App\Models\JobCardTemplate;
use App\Models\VehicleType;

final class AutomationCatalog
{
    /** @return array<int,array{value:string,label:string}> */
    public function sections(): array
    {
        return [
            ['value' => 'stock', 'label' => 'Stock'],
            ['value' => 'workshop scheduler', 'label' => 'Workshop Scheduler'],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function rules(string $section, int $dealerId): array
    {
        return match ($section) {
            'stock' => [
                $this->rule('Purchase Price', 'number', ['<', '<=', '=', '>=', '>']),
                $this->rule('Marked Ready for Sale', 'select', ['=', '!='], [
                    ['value' => 'yes', 'label' => 'Yes'],
                    ['value' => 'no', 'label' => 'No'],
                ]),
                $this->rule('Vehicle Category', 'select', ['=', '!='], VehicleType::query()
                    ->where('dealer_id', $dealerId)->where('status', 'active')->orderBy('name')->get()
                    ->map(fn (VehicleType $type): array => [
                        'value' => (string) $type->getKey(),
                        'label' => $type->name ?: ucfirst((string) $type->type),
                    ])->all()),
            ],
            'workshop scheduler' => [
                $this->rule('Job Status', 'select', ['=', '!='], [
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'awaiting approval', 'label' => 'Awaiting approval'],
                    ['value' => 'closed', 'label' => 'Closed'],
                ]),
            ],
            default => [],
        };
    }

    /** @return array<int,array<string,mixed>> */
    public function actions(string $section, int $dealerId): array
    {
        return match ($section) {
            'stock' => [
                $this->action('Add Cost', Cost::query()->where('dealer_id', $dealerId)
                    ->where('status', 'active')->orderBy('category')->orderBy('name')->get()
                    ->map(fn (Cost $cost): array => [
                        'value' => (string) $cost->getKey(),
                        'label' => $cost->name.' ('.($cost->category_key?->label() ?: $cost->category ?: 'Other').')',
                    ])->all()),
                $this->action('Add Job Card', JobCardTemplate::query()->where('dealer_id', $dealerId)
                    ->where('status', 'active')->orderBy('title')->get()
                    ->map(fn (JobCardTemplate $template): array => [
                        'value' => (string) $template->getKey(),
                        'label' => $template->title,
                    ])->all()),
            ],
            'workshop scheduler' => [
                $this->action('Send Email', EmailTemplate::query()->where('dealer_id', $dealerId)
                    ->where('status', 'active')->where('name', 'Workshop Booking')
                    ->orderBy('subject')->get()
                    ->map(fn (EmailTemplate $template): array => [
                        'value' => (string) $template->getKey(),
                        'label' => $template->name.' - '.$template->subject,
                    ])->all(), true),
            ],
            default => [],
        };
    }

    /** @return array<string,mixed> */
    private function rule(string $title, string $type, array $operators, array $values = []): array
    {
        return compact('title', 'type', 'operators', 'values');
    }

    /** @return array<string,mixed> */
    private function action(string $title, array $values, bool $hasTiming = false): array
    {
        return compact('title', 'values', 'hasTiming');
    }
}
