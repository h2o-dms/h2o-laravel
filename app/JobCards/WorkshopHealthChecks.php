<?php

namespace App\JobCards;

use App\Models\JobCard;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Mpdf\Mpdf;

final class WorkshopHealthChecks
{
    public function options(int $dealerId): Builder
    {
        return DB::table('health_checks')->where('dealer_id', $dealerId)->where('status', 'active')->orderBy('name');
    }

    public function catalogue(int $dealerId): Builder
    {
        return DB::table('health_items')->whereIn('dealer_id', [0, $dealerId])
            ->where('status', 'active')->orderBy('display_order')->orderBy('id');
    }

    public function assigned(JobCard $job): Builder
    {
        return DB::table('job_cards_health')->where('job_card_id', $job->id)->where('dealer_id', $job->dealer_id);
    }

    public function assign(JobCard $job, int $checkId): void
    {
        $check = $job->dealer->health_check_enabled ? $this->options($job->dealer_id)->where('id', $checkId)->first() : null;
        if (! $check) {
            throw ValidationException::withMessages(['health_check_id' => 'Choose an active health check for this dealer.']);
        }

        $assigned = $this->assigned($job)->first();
        if ($assigned) {
            if ((int) $assigned->health_check_id === $checkId) {
                return;
            }
            throw ValidationException::withMessages(['health_check_id' => 'Remove the existing draft before applying another health check.']);
        }

        $items = $this->templateItems($job->dealer_id, $check->items);
        if ($items === []) {
            throw ValidationException::withMessages(['health_check_id' => 'This health check has no active items.']);
        }

        DB::table('job_cards_health')->insert([
            'job_card_id' => $job->id, 'dealer_id' => $job->dealer_id, 'health_check_id' => $checkId,
            'name' => $check->name, 'technician_id' => $job->extra()->value('technician_id') ?: 0,
            'items' => json_encode($items, JSON_THROW_ON_ERROR),
        ]);
    }

    public function itemIds(string $json): array
    {
        return collect(json_decode($json, true) ?: [])
            ->flatMap(fn ($item) => is_array($item) ? ($item['items'] ?? []) : [$item])
            ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
    }

    public function items(object $assigned): array
    {
        $items = array_values(array_filter(json_decode($assigned->items, true) ?: [],
            fn ($item) => is_array($item) && isset($item['itemId'], $item['title'])));
        if ($items || $assigned->completed_at || ! $assigned->health_check_id) {
            return $items;
        }

        $template = $this->options($assigned->dealer_id)->where('id', $assigned->health_check_id)->value('items');

        return $template ? $this->templateItems($assigned->dealer_id, $template) : [];
    }

    private function templateItems(int $dealerId, string $template): array
    {
        $ids = $this->itemIds($template);
        $catalogue = $this->catalogue($dealerId)->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $catalogue->get($id))->filter()->values()
            ->map(fn (object $item): array => [
                'itemId' => (int) $item->id, 'title' => $item->title, 'section' => $item->section,
                'quoteInfo' => $item->quote_info ?? '', 'costId' => (int) ($item->cost_id ?? 0),
                'costQty' => $item->cost_quantity ?? '1.00', 'severity' => '', 'note' => '', 'media' => [],
            ])->all();
    }

    public function quoteItems(object $assigned): array
    {
        return array_values(array_filter($this->items($assigned),
            fn (array $item) => in_array($item['severity'] ?? '', ['amber', 'red'], true)));
    }

    public function pdf(JobCard $job, object $assigned): string
    {
        File::ensureDirectoryExists(storage_path('framework/cache/mpdf'));
        $pdf = new Mpdf(['format' => 'A4', 'tempDir' => storage_path('framework/cache/mpdf')]);
        $pdf->WriteHTML(view('job-cards.health-check', ['job' => $job, 'check' => $assigned, 'items' => $this->items($assigned)])->render());

        return $pdf->Output('', 'S');
    }
}
