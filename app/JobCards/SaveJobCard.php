<?php

namespace App\JobCards;

use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardPipeline;
use App\Models\JobCardWorkCategory;
use App\Models\Part;
use App\Models\PaymentPartner;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveJobCard
{
    public function __construct(
        private readonly JobCardActivityLogger $activity,
        private readonly JobCardAuditSnapshot $auditSnapshot,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, User $actor, ?JobCard $jobCard = null): JobCard
    {
        return DB::transaction(function () use ($data, $actor, $jobCard): JobCard {
            $dealerId = (int) $actor->dealer_id;
            if ($jobCard?->exists) {
                $jobCard = JobCard::query()->forDealer($dealerId)->lockForUpdate()->findOrFail($jobCard->id);
                if ($jobCard->archived || ! in_array($jobCard->status, ['active', 'awaiting approval'], true)) {
                    throw ValidationException::withMessages(['job_card' => 'Only current open job cards can be edited.']);
                }
            }
            $existing = $jobCard?->exists ? JobCardData::forForm($jobCard) : null;
            $before = $jobCard?->exists ? $this->auditSnapshot->capture($jobCard) : [];
            $contact = $this->contact($data['contact_id'] ?? null, $dealerId);
            $vehicle = $this->vehicle($data['vehicle_id'] ?? null, $dealerId);

            $this->validateReferences($data, $dealerId, $jobCard);

            if (! $jobCard) {
                Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
                $jobCard = new JobCard;
                $jobCard->dealer_id = $dealerId;
                $jobCard->number = ((int) JobCard::query()
                    ->forDealer($dealerId)
                    ->lockForUpdate()
                    ->max('number')) + 1;
                $jobCard->created_date = now('UTC');
                $jobCard->created_by = $actor->name;
                $jobCard->archived = false;
                $jobCard->xero_id = null;
            }

            $jobCard->fill([
                'contact_id' => $contact?->getKey(),
                'contact_name' => $contact ? $this->contactName($contact) : null,
                'contact_email' => $contact?->email,
                'contact_phone' => $contact?->mobile ?: $contact?->phone_number,
                'address' => $contact ? $this->contactAddress($contact) : null,
                'vehicle_id' => $vehicle?->getKey(),
                'registration' => strtoupper(trim((string) $data['registration'])),
                'vehicle_make' => $vehicle?->make_name ?: trim((string) ($data['vehicle_make'] ?? '')),
                'vehicle_model' => $vehicle?->model_name ?: trim((string) ($data['vehicle_model'] ?? '')),
                'vehicle_trim' => $vehicle?->trim ?: trim((string) ($data['vehicle_trim'] ?? '')),
                'vehicle_vin' => $vehicle?->chassis ?: $this->nullableString($data['vehicle_vin'] ?? null),
                'vehicle_engine' => $vehicle?->extra?->engine ?: $this->nullableString($data['vehicle_engine'] ?? null),
                'vehicle_fuel' => $vehicle?->extra?->fuel ?: $this->nullableString($data['vehicle_fuel'] ?? null),
                'date_first_reg' => $vehicle?->extra?->first_reg?->toDateString() ?: ($data['date_first_reg'] ?? null),
                'previous_registration' => $this->nullableString($data['previous_registration'] ?? null),
                'date' => $this->toUtc((string) $data['date']),
                'status' => $existing ? $jobCard->status : 'active',
                'priority' => (int) $data['priority'],
                'legacy_type_id' => null,
                'job_card_pipeline_id' => $data['job_card_pipeline_id'] ?? null,
                'job_card_work_category_id' => $data['job_card_work_category_id'] ?? null,
                'warranty_partner_id' => $data['warranty_partner_id'] ?? null,
            ]);

            $linePayloads = $this->linePayloads($data['lines'], $dealerId, $jobCard);
            $jobCard->total = number_format(collect($linePayloads)->sum('total'), 2, '.', '');
            $jobCard->save();

            if ($data['link_vehicle_to_contact'] ?? false) {
                app(LinkJobCardVehicle::class)->handle($jobCard, $actor, (bool) ($data['reassign_vehicle_contact'] ?? false));
            }

            $extraPayload = [
                'technician_id' => (int) ($data['technician_id'] ?? 0),
                'technician_name' => $this->technician($data['technician_id'] ?? null, $dealerId)?->name,
                'odometer' => $data['odometer'] ?? null,
                'odometer_type' => $data['odometer_type'] ?? null,
                'instructions' => $this->nullableString($data['instructions'] ?? null),
                'next_service' => isset($data['next_service'])
                    ? CarbonImmutable::parse($data['next_service'], config('h2o.display_timezone'))->utc()
                    : null,
                'next_service_odometer' => $data['next_service_odometer'] ?? null,
                'next_service_odometer_type' => $data['next_service_odometer_type'] ?? null,
                'claim_number' => $this->nullableString($data['claim_number'] ?? null),
                'reference' => $this->nullableString($data['reference'] ?? null),
                'job_description' => $this->nullableString($data['job_description'] ?? null),
                'advisor_notes' => $this->nullableString($data['advisor_notes'] ?? null),
            ];

            if ($existing && ($existing['technician_id'] ?? null) !== ($data['technician_id'] ?? null)) {
                $extraPayload['sent_to_technician'] = false;
                $extraPayload['send_to_technician_date'] = null;
            }

            if (! $jobCard->extra()->exists()) {
                $extraPayload['files'] = '[]';
            }

            $jobCard->extra()->updateOrCreate(['id' => $jobCard->getKey()], $extraPayload);

            $jobCard->jobCardLines()->delete();
            $jobCard->jobCardLines()->createMany($linePayloads);

            $jobCard->jobCardFaults()->delete();
            $jobCard->jobCardFaults()->createMany(collect($data['faults'])
                ->map(fn (string $fault): array => ['description' => trim($fault)])
                ->all());

            $this->syncSchedules($jobCard, $data['schedules'], $dealerId);
            $this->syncVehicleDetail($jobCard, $data['vehicle_detail']);

            $jobCard->refresh();
            $after = $this->auditSnapshot->capture($jobCard);
            $this->activity->record(
                $jobCard,
                $actor,
                $existing ? 'updated' : 'created',
                $existing ? 'changes' : 'general',
                $existing ? 'Job card details updated' : 'Job card created',
                $this->activity->changes($before, $after),
            );

            return $jobCard->fresh();
        });
    }

    private function contact(mixed $id, int $dealerId): ?Contact
    {
        return $id ? Contact::query()->forDealer($dealerId)->where('status', 'active')->findOrFail($id) : null;
    }

    private function vehicle(mixed $id, int $dealerId): ?Vehicle
    {
        return $id ? Vehicle::query()->forDealer($dealerId)->with('extra')->findOrFail($id) : null;
    }

    private function technician(mixed $id, int $dealerId): ?User
    {
        if (! $id) {
            return null;
        }

        $technician = User::query()
            ->forDealer($dealerId)
            ->where('status', 'active')
            ->whereKey($id)
            ->whereRaw(
                "LOWER(TRIM(CASE WHEN TRIM(COALESCE(type, '')) != '' THEN type ELSE permissions END)) = ?",
                ['technician'],
            )
            ->first();

        if (! $technician) {
            throw ValidationException::withMessages([
                'technician_id' => 'The selected technician is not available for this dealer.',
            ]);
        }

        return $technician;
    }

    /** @param array<string, mixed> $data */
    private function validateReferences(array $data, int $dealerId, ?JobCard $jobCard): void
    {
        if ($jobCard && strtolower(trim((string) $jobCard->status)) === 'closed') {
            throw ValidationException::withMessages(['status' => 'Closed job cards are immutable. Corrections will use a credit note.']);
        }

        $closedPipelineEnabled = (bool) Dealer::query()->findOrFail($dealerId)->closed_pipeline_enabled;
        if ($closedPipelineEnabled && empty($data['job_card_work_category_id'])) {
            throw ValidationException::withMessages(['job_card_work_category_id' => 'Select a closed pipeline.']);
        }

        $checks = [
            'job_card_pipeline_id' => JobCardPipeline::query()->forDealer($dealerId)->where('status', 'active'),
            'job_card_work_category_id' => $closedPipelineEnabled
                ? JobCardWorkCategory::query()->closedPipelines()
                : JobCardWorkCategory::query()->availableToDealer($dealerId)->where('status', 'active')->where(fn ($query) => $query->whereNull('job_status')->orWhere('job_status', 'active')),
            'warranty_partner_id' => PaymentPartner::query()->forDealer($dealerId)->warrantyProviders(),
        ];

        foreach ($checks as $field => $query) {
            if (! empty($data[$field]) && ! $query->whereKey($data[$field])->exists()) {
                throw ValidationException::withMessages([$field => 'The selected option is not available for this dealer.']);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function linePayloads(array $lines, int $dealerId, JobCard $jobCard): array
    {
        $existingLines = $jobCard->jobCardLines()->get(['item_type', 'item_id', 'vat_type_id']);
        $existingItems = $existingLines
            ->map(fn ($line): string => "{$line->item_type}:{$line->item_id}")
            ->all();
        $existingVatTypeIds = $existingLines->pluck('vat_type_id')->filter()->map(
            fn (mixed $id): int => (int) $id,
        )->all();

        return collect($lines)->map(function (array $line, int $order) use ($dealerId, $existingItems, $existingVatTypeIds): array {
            $itemKey = "{$line['item_type']}:{$line['item_id']}";
            $query = $line['item_type'] === 'part'
                ? Part::query()->forDealer($dealerId)
                : Cost::query()->forDealer($dealerId);

            if (! in_array($itemKey, $existingItems, true)) {
                $query->where('status', 'active');
            }

            $item = $query->find($line['item_id']);

            if (! $item) {
                throw ValidationException::withMessages([
                    "lines.{$order}.item_id" => 'The selected part or cost is not available for this dealer.',
                ]);
            }

            $quantity = (float) $line['quantity'];
            $price = (float) $line['unit_price_net'];
            $discount = (float) $line['discount_rate'];
            $total = round($quantity * $price * (1 - $discount / 100), 2);
            $description = trim((string) $item->name);
            $vatType = $this->lineVatType($line, $item, $dealerId, $order, $existingVatTypeIds);
            $vatRate = $vatType?->rate ?? $line['vat_rate'];

            return [
                'item_id' => (int) $item->getKey(),
                'item_type' => $line['item_type'],
                'description' => $description,
                'qty' => number_format($quantity, 2, '.', ''),
                'price' => number_format($price, 2, '.', ''),
                'vat' => number_format((float) $vatRate, 2, '.', ''),
                'vat_type_id' => $vatType?->getKey(),
                'discount' => number_format($discount, 2, '.', ''),
                'total' => number_format($total, 2, '.', ''),
                'code' => $line['item_type'] === 'part' ? (string) $item->code : (string) $item->name,
                'processed' => false,
                'order' => $order,
                'additional_description' => $this->nullableString($line['additional_description'] ?? null) ?? $description,
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<int, int>  $existingVatTypeIds
     */
    private function lineVatType(
        array $line,
        Part|Cost $item,
        int $dealerId,
        int $order,
        array $existingVatTypeIds,
    ): ?VatType {
        $vatTypeId = (int) ($line['vat_type_id'] ?? 0);

        if ($vatTypeId === 0) {
            return null;
        }

        $vatType = VatType::query()
            ->forDealer($dealerId)
            ->where('type', 'sales')
            ->find($vatTypeId);
        $defaultId = $item instanceof Part
            ? (int) ($item->extra?->service_vat_type_id ?? 0)
            : (int) ($item->sales_vat_type_id ?? 0);
        $isExisting = in_array($vatTypeId, $existingVatTypeIds, true);
        $hasScope = $item instanceof Part
            ? (bool) $vatType?->parts && $vatType?->parts_type === 'service'
            : in_array($item->category_key->value, $vatType?->cost_categories ?? [], true);

        if ($vatType === null
            || ($vatType->status !== 'active' && ! $isExisting && $defaultId !== $vatTypeId)
            || (! $hasScope && ! $isExisting && $defaultId !== $vatTypeId)) {
            throw ValidationException::withMessages([
                "lines.{$order}.vat_type_id" => 'The selected VAT rate is not available for this job card line.',
            ]);
        }

        return $vatType;
    }

    /** @param array<int, array<string, mixed>> $schedules */
    private function syncSchedules(JobCard $jobCard, array $schedules, int $dealerId): void
    {
        $submittedIds = collect($schedules)->pluck('id')->filter()->map(fn ($id): int => (int) $id);

        $jobCard->scheduleEntries()->where('status', 'active')->whereNotIn('id', $submittedIds)
            ->update(['status' => 'archived']);

        foreach ($schedules as $index => $schedule) {
            $technician = User::query()
                ->forDealer($dealerId)
                ->where('status', 'active')
                ->whereKey($schedule['user_id'])
                ->whereRaw(
                    "LOWER(TRIM(CASE WHEN TRIM(COALESCE(type, '')) != '' THEN type ELSE permissions END)) = ?",
                    ['technician'],
                )
                ->first();

            if (! $technician) {
                throw ValidationException::withMessages([
                    "schedules.{$index}.user_id" => 'The selected technician is not available for this dealer.',
                ]);
            }

            $entry = ! empty($schedule['id'])
                ? ScheduleEntry::query()
                    ->where('dealer_id', $dealerId)
                    ->where('job_id', $jobCard->getKey())
                    ->where('status', 'active')
                    ->find($schedule['id'])
                : null;

            if (! empty($schedule['id']) && ! $entry) {
                throw ValidationException::withMessages([
                    "schedules.{$index}.id" => 'The selected appointment does not belong to this job card.',
                ]);
            }

            $entry ??= new ScheduleEntry([
                'dealer_id' => $dealerId,
                'job_id' => $jobCard->getKey(),
                'created_date' => now('UTC'),
                'status' => 'active',
            ]);
            $entry->fill([
                'user_id' => $technician->getKey(),
                'start' => $this->toUtc((string) $schedule['start']),
                'length' => (int) $schedule['length'],
                'details' => $this->nullableString($schedule['details'] ?? null),
            ])->save();
        }
    }

    /** @param array<string, mixed> $details */
    private function syncVehicleDetail(JobCard $jobCard, array $details): void
    {
        $details = Arr::map($details, fn (mixed $value): mixed => is_string($value) ? $this->nullableString($value) : $value);

        if (collect($details)->filter(fn (mixed $value): bool => filled($value))->isEmpty()) {
            $jobCard->vehicleDetail()->delete();

            return;
        }

        $jobCard->vehicleDetail()->updateOrCreate(['job_card_id' => $jobCard->getKey()], $details);
    }

    private function toUtc(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d\TH:i', $date, config('h2o.display_timezone'))->utc();
    }

    private function contactName(Contact $contact): string
    {
        return trim((string) $contact->name) ?: trim(implode(' ', array_filter([$contact->first_name, $contact->last_name])));
    }

    private function contactAddress(Contact $contact): ?string
    {
        return is_array($contact->address)
            ? $this->nullableString(collect($contact->address)->flatten()->filter()->implode(', '))
            : $this->nullableString($contact->address);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
