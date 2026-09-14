<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\JobCardLine;
use App\Models\ScheduleEntry;

final class JobCardAuditSnapshot
{
    /** @return array<string, mixed> */
    public function capture(JobCard $jobCard): array
    {
        $jobCard->load([
            'contact',
            'extra.technician',
            'jobCardFaults',
            'jobCardLines',
            'pipeline',
            'scheduleEntries.user',
            'vehicle',
            'vehicleDetail',
            'warrantyPartner',
            'workCategory',
        ]);

        $timezone = config('h2o.display_timezone');
        $priority = ['Standard', 'Medium', 'High'][(int) $jobCard->priority] ?? 'Standard';
        $snapshot = [
            'Customer' => $jobCard->contact?->name ?: $jobCard->contact_name,
            'Registration' => $jobCard->registration,
            'Vehicle make' => $jobCard->vehicle_make,
            'Vehicle model' => $jobCard->vehicle_model,
            'Vehicle derivative' => $jobCard->vehicle_trim,
            'VIN' => $jobCard->vehicle_vin,
            'Engine' => $jobCard->vehicle_engine,
            'Fuel type' => $jobCard->vehicle_fuel,
            'First registration date' => $jobCard->date_first_reg?->toDateString(),
            'Previous registration' => $jobCard->previous_registration,
            'Job date' => $jobCard->date?->clone()->setTimezone($timezone)->format('Y-m-d H:i'),
            'Status' => $this->statusLabel($jobCard->status),
            'Priority' => $priority,
            'Pipeline' => $jobCard->pipeline?->name,
            'Work category' => $jobCard->workCategory?->name,
            'Warranty provider' => $jobCard->warrantyPartner?->name,
            'Reference' => $jobCard->extra?->reference,
            'Claim number' => $jobCard->extra?->claim_number,
            'Customer instructions' => JobCardData::plainText($jobCard->extra?->instructions),
            'Job description' => JobCardData::plainText($jobCard->extra?->job_description),
            'Advisor notes' => JobCardData::plainText($jobCard->extra?->advisor_notes),
            'Primary technician' => $jobCard->extra?->technician?->name ?: $jobCard->extra?->technician_name,
            'Odometer' => $jobCard->extra?->odometer,
            'Odometer unit' => $this->odometerType($jobCard->extra?->odometer_type),
            'Next service' => $jobCard->extra?->next_service?->clone()->setTimezone($timezone)->toDateString(),
            'Next service odometer' => $jobCard->extra?->next_service_odometer,
            'Reported faults' => $jobCard->jobCardFaults->pluck('description')->filter()->values()->all(),
            'Parts and costs' => $jobCard->jobCardLines
                ->sortBy([['order', 'asc'], ['id', 'asc']])
                ->map(fn (JobCardLine $line): string => $this->lineLabel($line))
                ->values()->all(),
            'Appointments' => $jobCard->scheduleEntries
                ->whereIn('status', ['active', 'complete'])
                ->sortBy('start')
                ->map(fn (ScheduleEntry $entry): string => $this->appointmentLabel($entry, $timezone))
                ->values()->all(),
        ];

        foreach ($this->inspectionLabels() as $field => $label) {
            $snapshot[$label] = $jobCard->vehicleDetail?->{$field};
        }

        return collect($snapshot)
            ->reject(fn (mixed $value): bool => $value === null || $value === '' || $value === [])
            ->all();
    }

    private function lineLabel(JobCardLine $line): string
    {
        $description = trim((string) ($line->additional_description ?: $line->description));
        $code = trim((string) $line->code);

        return trim(implode(' | ', array_filter([
            strtoupper((string) $line->item_type),
            $code,
            $description,
            "Qty {$line->qty}",
            "Net {$line->price}",
            "VAT {$line->vat}%",
            (float) $line->discount > 0 ? "Discount {$line->discount}%" : null,
        ])));
    }

    private function appointmentLabel(ScheduleEntry $entry, string $timezone): string
    {
        $start = $entry->start?->clone()->setTimezone($timezone)->format('Y-m-d H:i') ?: 'No date';

        return trim(implode(' | ', array_filter([
            $entry->user?->name ?: 'Unknown technician',
            $start,
            "{$entry->length} minutes",
            ucfirst((string) $entry->status),
            $entry->details,
        ])));
    }

    private function statusLabel(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'active' => 'Active',
            'awaiting approval' => 'Awaiting approval',
            'closed' => 'Closed',
            'archived' => 'Archived',
            default => ucfirst(trim((string) $status)),
        };
    }

    private function odometerType(mixed $value): ?string
    {
        $value = strtolower(trim((string) $value));

        return match ($value) {
            'km', 'kilometres', 'kilometers' => 'KM',
            'miles', 'mile' => 'Miles',
            default => $value !== '' ? ucfirst($value) : null,
        };
    }

    /** @return array<string, string> */
    private function inspectionLabels(): array
    {
        return [
            'mileage' => 'Inspection mileage',
            'odometer_type' => 'Inspection odometer unit',
            'tyre_size' => 'Tyre size',
            'lf' => 'Front left tyre',
            'rf' => 'Front right tyre',
            'lr' => 'Rear left tyre',
            'rr' => 'Rear right tyre',
            'spare' => 'Spare tyre',
            'nut_location' => 'Wheel nut location',
            'fb' => 'Front brakes',
            'rb' => 'Rear brakes',
            'oil_type' => 'Oil type',
            'oil_amount' => 'Oil amount',
            'gear_oil' => 'Gear oil',
            'coolant_amount' => 'Coolant',
            'ad_blue_amount' => 'AdBlue',
        ];
    }
}
