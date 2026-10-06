<?php

namespace App\Automations;

use App\JobCards\JobCardActivityLogger;
use App\JobCards\JobCardAuditSnapshot;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardPipeline;
use App\Models\JobCardTemplate;
use App\Models\JobCardWorkCategory;
use App\Models\Part;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CreateJobCardFromTemplate
{
    public function __construct(
        private readonly JobCardActivityLogger $activity,
        private readonly JobCardAuditSnapshot $snapshot,
    ) {}

    public function handle(Vehicle $vehicle, JobCardTemplate $template, User $actor, string $automationTitle): JobCard
    {
        return DB::transaction(function () use ($vehicle, $template, $actor, $automationTitle): JobCard {
            Dealer::query()->whereKey($vehicle->dealer_id)->lockForUpdate()->firstOrFail();
            $vehicle->loadMissing(['extra', 'vehicleType']);
            $template = JobCardTemplate::query()->where('dealer_id', $vehicle->dealer_id)
                ->where('status', 'active')->findOrFail($template->getKey());
            $workCategoryId = JobCardWorkCategory::query()->canonical()->where('status', 'active')
                ->where('name', 'Internal Work')->value('id');
            $pipelineId = JobCardPipeline::query()->where('dealer_id', $vehicle->dealer_id)
                ->where('status', 'active')->orderByDesc('is_default')->orderBy('id')->value('id');
            $date = $vehicle->date_bought ?: now('UTC');

            $jobCard = JobCard::query()->create([
                'dealer_id' => $vehicle->dealer_id,
                'date' => $date,
                'created_date' => now('UTC'),
                'created_by' => 'Automation: '.$automationTitle,
                'contact_id' => null,
                'registration' => $vehicle->registration,
                'status' => 'active',
                'number' => ((int) JobCard::query()->where('dealer_id', $vehicle->dealer_id)
                    ->lockForUpdate()->max('number')) + 1,
                'total' => 0,
                'priority' => 0,
                'legacy_type_id' => null,
                'vehicle_id' => $vehicle->getKey(),
                'vehicle_make' => $vehicle->make_name ?: '',
                'vehicle_trim' => $vehicle->trim ?: '',
                'vehicle_model' => $vehicle->model_name,
                'vehicle_vin' => $vehicle->chassis,
                'vehicle_engine' => $vehicle->extra?->engine,
                'vehicle_fuel' => $vehicle->extra?->fuel,
                'date_first_reg' => $vehicle->extra?->first_reg?->toDateString(),
                'job_card_pipeline_id' => $pipelineId,
                'job_card_work_category_id' => $workCategoryId,
                'archived' => false,
            ]);

            $lines = collect($this->decode($template->lines))->map(function (mixed $line, int $order) use ($vehicle): array {
                if (! is_array($line)) {
                    throw new RuntimeException('The job card template contains an invalid line.');
                }
                $type = strtolower(trim((string) ($line['lineType'] ?? $line['item_type'] ?? '')));
                $itemId = (int) ($line['lineLink'] ?? $line['item_id'] ?? 0);
                $item = match ($type) {
                    'cost' => Cost::query()->where('dealer_id', $vehicle->dealer_id)->where('status', 'active')->find($itemId),
                    'part' => Part::query()->with('extra.serviceVatType')->where('dealer_id', $vehicle->dealer_id)->where('status', 'active')->find($itemId),
                    default => null,
                };
                if (! $item) {
                    throw new RuntimeException("Template line {$order} references an unavailable {$type} item #{$itemId}.");
                }
                if ($item instanceof Cost) {
                    $item->loadMissing('salesVatType');
                }
                $quantity = (float) ($line['quantity'] ?? $line['lineQTY'] ?? $line['qty'] ?? 1);
                $price = (float) ($line['unit_price_net'] ?? $line['linePrice'] ?? $line['price'] ?? 0);
                $discount = (float) ($line['discount_rate'] ?? $line['lineDiscount'] ?? $line['discount'] ?? 0);
                $net = round($quantity * $price * (1 - ($discount / 100)), 2);
                $vatType = $item instanceof Cost ? $item->salesVatType : $item->extra?->serviceVatType;
                $vatRate = (float) ($vatType?->rate ?? $line['vat_rate'] ?? $line['lineVAT'] ?? $line['vat'] ?? 0);
                $description = trim((string) $item->name);

                return [
                    'item_id' => $itemId,
                    'item_type' => $type,
                    'description' => $description,
                    'qty' => number_format($quantity, 2, '.', ''),
                    'price' => number_format($price, 2, '.', ''),
                    'vat' => number_format($vatRate, 2, '.', ''),
                    'vat_type_id' => $vatType?->getKey(),
                    'discount' => number_format($discount, 2, '.', ''),
                    'total' => number_format($net, 2, '.', ''),
                    'code' => $item instanceof Part ? (string) $item->code : (string) $item->name,
                    'processed' => false,
                    'order' => $order,
                    'additional_description' => trim((string) ($line['lineAdditionalDescription'] ?? $line['additional_description'] ?? '')) ?: $description,
                ];
            })->values();

            $jobCard->jobCardLines()->createMany($lines->all());
            $jobCard->update(['total' => number_format((float) $lines->sum('total'), 2, '.', '')]);
            $jobCard->extra()->create([
                'technician_id' => 0,
                'odometer' => $vehicle->extra?->odometer,
                'odometer_type' => $vehicle->extra?->odometer_type,
                'instructions' => $template->title,
                'files' => '[]',
            ]);
            $jobCard->jobCardFaults()->createMany(collect($this->decode($template->faults))
                ->map(fn (mixed $fault): ?array => is_array($fault)
                    ? ['description' => trim((string) ($fault['description'] ?? $fault['fault'] ?? ''))]
                    : ['description' => trim((string) $fault)])
                ->filter(fn (?array $fault): bool => filled($fault['description'] ?? null))->all());
            $jobCard = $jobCard->fresh(['jobCardLines', 'extra']);
            $this->activity->record(
                $jobCard,
                $actor,
                'created_by_automation',
                'general',
                "Job card created by automation: {$automationTitle}",
                $this->activity->changes([], $this->snapshot->capture($jobCard)),
                [
                    'automation' => $automationTitle,
                    'template_id' => $template->getKey(),
                ],
            );

            return $jobCard;
        }, 3);
    }

    /** @return array<int,mixed> */
    private function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = is_string($value) && trim($value) !== '' ? json_decode($value, true) : [];

        return is_array($decoded) ? $decoded : [];
    }
}
