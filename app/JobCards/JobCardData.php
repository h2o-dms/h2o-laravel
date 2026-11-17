<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\JobCardLine;
use App\Models\ScheduleEntry;

final class JobCardData
{
    /** @return array<string, mixed> */
    public static function forForm(JobCard $jobCard): array
    {
        $timezone = config('h2o.display_timezone');

        return [
            'id' => (int) $jobCard->getKey(),
            'number' => (int) $jobCard->number,
            'contact_id' => $jobCard->contact_id ? (int) $jobCard->contact_id : null,
            'contact_name' => $jobCard->contact?->name ?: $jobCard->contact_name,
            'contact_email' => $jobCard->contact?->email ?: $jobCard->contact_email,
            'contact_alt_email' => $jobCard->contact?->alt_email,
            'contact_phone' => $jobCard->contact?->mobile ?: $jobCard->contact?->phone_number ?: $jobCard->contact_phone,
            'vehicle_id' => $jobCard->vehicle_id ? (int) $jobCard->vehicle_id : null,
            'registration' => $jobCard->registration,
            'vehicle_make' => $jobCard->vehicle_make,
            'vehicle_model' => $jobCard->vehicle_model,
            'vehicle_trim' => $jobCard->vehicle_trim,
            'vehicle_vin' => $jobCard->vehicle_vin,
            'vehicle_engine' => $jobCard->vehicle_engine,
            'vehicle_fuel' => $jobCard->vehicle_fuel,
            'date_first_reg' => $jobCard->date_first_reg?->toDateString(),
            'previous_registration' => $jobCard->previous_registration,
            'date' => $jobCard->date?->clone()->setTimezone($timezone)->format('Y-m-d\TH:i'),
            'status' => strtolower(trim((string) $jobCard->status)),
            'priority' => (int) $jobCard->priority,
            'job_card_pipeline_id' => $jobCard->job_card_pipeline_id ? (int) $jobCard->job_card_pipeline_id : null,
            'job_card_work_category_id' => $jobCard->job_card_work_category_id ? (int) $jobCard->job_card_work_category_id : null,
            'warranty_partner_id' => $jobCard->warranty_partner_id ? (int) $jobCard->warranty_partner_id : null,
            'reference' => $jobCard->extra?->reference,
            'claim_number' => $jobCard->extra?->claim_number,
            'instructions' => $jobCard->extra?->instructions,
            'job_description' => $jobCard->extra?->job_description,
            'advisor_notes' => $jobCard->extra?->advisor_notes,
            'technician_id' => $jobCard->extra?->technician_id
                ? (int) $jobCard->extra->technician_id
                : null,
            'technician_name' => $jobCard->extra?->technician?->name ?: $jobCard->extra?->technician_name,
            'sent_to_technician' => (bool) $jobCard->extra?->sent_to_technician,
            'sent_to_technician_at' => $jobCard->extra?->send_to_technician_date?->toIso8601String(),
            'odometer' => $jobCard->extra?->odometer,
            'odometer_type' => self::odometerType($jobCard->extra?->odometer_type),
            'next_service' => $jobCard->extra?->next_service?->setTimezone($timezone)->toDateString(),
            'next_service_odometer' => $jobCard->extra?->next_service_odometer,
            'next_service_odometer_type' => self::odometerType($jobCard->extra?->next_service_odometer_type),
            'faults' => $jobCard->jobCardFaults->pluck('description')->values()->all(),
            'lines' => $jobCard->jobCardLines->map(fn (JobCardLine $line): array => [
                'id' => (int) $line->getKey(),
                'item_type' => $line->item_type,
                'item_id' => (int) $line->item_id,
                'item_code' => $line->code,
                'description' => $line->description,
                'additional_description' => $line->additional_description,
                'quantity' => (string) $line->qty,
                'unit_price_net' => (string) $line->price,
                'discount_rate' => (string) $line->discount,
                'vat_type_id' => $line->vat_type_id ? (int) $line->vat_type_id : null,
                'vat_rate' => (string) $line->vat,
                'line_total_net' => (string) $line->total,
                'credited_quantity' => number_format((float) $line->creditNoteLines->sum('quantity'), 3, '.', ''),
            ])->values()->all(),
            'schedules' => $jobCard->scheduleEntries->map(fn (ScheduleEntry $entry): array => [
                'id' => (int) $entry->getKey(),
                'user_id' => (int) $entry->user_id,
                'technician_name' => $entry->user?->name,
                'start' => $entry->start?->clone()->setTimezone($timezone)->format('Y-m-d\TH:i'),
                'length' => (int) $entry->length,
                'details' => $entry->details,
            ])->values()->all(),
            'vehicle_detail' => collect([
                'mileage', 'odometer_type', 'tyre_size', 'lf', 'rf', 'lr', 'rr', 'spare',
                'nut_location', 'fb', 'rb', 'oil_type', 'oil_amount', 'gear_oil',
                'coolant_amount', 'ad_blue_amount',
            ])->mapWithKeys(fn (string $field): array => [
                $field => $field === 'odometer_type'
                    ? self::odometerType($jobCard->vehicleDetail?->{$field})
                    : $jobCard->vehicleDetail?->{$field},
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function forShow(JobCard $jobCard): array
    {
        return array_merge(self::forForm($jobCard), [
            'total_net' => (string) $jobCard->total,
            'total_vat' => number_format($jobCard->jobCardLines->sum(
                fn (JobCardLine $line): float => (float) $line->total * (float) $line->vat / 100,
            ), 2, '.', ''),
            'pipeline' => $jobCard->pipeline?->name,
            'work_category' => $jobCard->workCategory?->name,
            'closed_work_category' => $jobCard->closedWorkCategory && (int) $jobCard->closedWorkCategory->dealer_id === (int) $jobCard->dealer_id ? $jobCard->closedWorkCategory->name : null,
            'warranty_partner' => $jobCard->warrantyPartner?->name,
            'is_stock_vehicle' => $jobCard->vehicle?->isCurrentStock() ?? false,
            'created_by' => $jobCard->created_by,
            'created_date' => $jobCard->created_date?->toIso8601String(),
            'is_closed' => strtolower(trim((string) $jobCard->status)) === 'closed',
            'instructions_text' => self::plainText($jobCard->extra?->instructions),
            'submitted_for_approval_at' => $jobCard->submitted_for_approval_at?->toIso8601String(),
            'closed_at' => $jobCard->closed_at?->toIso8601String(),
            'closure_document_date' => $jobCard->closure_document_date?->toDateString(),
            'closure_net_total' => $jobCard->closure_net_total,
            'closure_vat_total' => $jobCard->closure_vat_total,
            'closure_gross_total' => $jobCard->closure_gross_total,
            'closure_parts_cost_net' => $jobCard->closure_parts_cost_net,
            'invoice_number' => $jobCard->financialDocument?->label(),
            'credit_notes' => $jobCard->creditNotes->map(fn ($credit): array => [
                'id' => (int) $credit->getKey(),
                'document' => $credit->financialDocument?->label(),
                'gross_total' => $credit->gross_total,
                'url' => $credit->financial_document_id
                    ? route('app.financial-documents.show', $credit->financial_document_id)
                    : null,
            ])->values()->all(),
        ]);
    }

    public static function plainText(mixed $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $value = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $value) ?? $value;
        $value = preg_replace('/<\s*br\s*\/?>/i', "\n", $value) ?? $value;
        $value = preg_replace('/<\/(?:p|div|li)>/i', "\n", $value) ?? $value;
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace("/\n{3,}/", "\n\n", $value) ?? $value;

        return trim($value) ?: null;
    }

    private static function odometerType(mixed $value): ?string
    {
        $value = strtolower(trim((string) $value));

        return match ($value) {
            'km', 'kilometres', 'kilometers' => 'km',
            'm', 'mi', 'mile', 'miles' => 'miles',
            default => null,
        };
    }
}
