<?php

namespace App\Integrations\Gowan;

use App\Models\BreakPeriod;
use App\Models\GowanExport;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\ScheduleTimeLog;
use App\Models\XeroSync;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;

final class GowanCsv
{
    public function rows(GowanExport $export): Generator
    {
        $headers = config('gowan_headers.'.$export->dataset);
        yield $headers;
        $rows = match ($export->dataset) {
            'customers' => $this->customers($export), 'parts' => $this->parts($export),
            'labour' => $this->labour($export), 'time' => $this->time($export),
        };
        foreach ($rows as $row) {
            yield array_map(fn ($header) => $this->cell($row[$header] ?? ''), $headers);
        }
    }

    private function jobs(GowanExport $export): Builder
    {
        [$start, $end] = $this->window($export);

        return JobCard::query()->where('dealer_id', $export->dealer_id)->where('status', 'closed')->where('archived', false)
            ->whereBetween('date', [$start, $end])->with(['extra', 'contact',
                'financialDocument' => fn ($q) => $q->where('dealer_id', $export->dealer_id), 'financialDocument.lines',
                'closedWorkCategory' => fn ($q) => $q->where(fn ($scope) => $scope->whereNull('dealer_id')->orWhere('dealer_id', $export->dealer_id)),
                'jobCardLines']);
    }

    private function parts(GowanExport $export): Generator
    {
        foreach ($this->jobs($export)->lazyById(100) as $job) {
            if (! $this->invoice($job)) {
                continue;
            }
            foreach ($this->lines($job) as $line) {
                if ($line['type'] !== 'part') {
                    continue;
                }
                $part = Part::query()->where('dealer_id', $export->dealer_id)->with(['lastSupplier' => fn ($q) => $q->where('dealer_id', $export->dealer_id)])->find($line['item_id']);
                yield $this->base($export, $job) + [
                    'Sales Dept code' => 'Service', 'Part Franchise' => $job->make ?? $job->vehicle_make ?? '',
                    'Part number' => $line['code'], 'Part Description' => $line['description'],
                    'Qty of Parts' => $line['quantity'], 'Part unit Price' => $line['unit'], '% Discount Applied' => $line['discount'],
                    'Total Invoice Price' => $line['net'], 'Account Code invoiced ' => $line['account'],
                    'Last Supplier' => $part?->lastSupplier?->name ?: trim(($part?->lastSupplier?->first_name ?? '').' '.($part?->lastSupplier?->last_name ?? '')),
                ];
            }
        }
        foreach (PartSale::query()->where('dealer_id', $export->dealer_id)->where('status', 'posted')
            ->whereDate('document_date', '>=', $export->from_date->toDateString())
            ->whereDate('document_date', '<=', $export->to_date->toDateString())
            ->with(['lines.part' => fn ($q) => $q->where('dealer_id', $export->dealer_id), 'lines.part.lastSupplier' => fn ($q) => $q->where('dealer_id', $export->dealer_id), 'financialDocument' => fn ($q) => $q->where('dealer_id', $export->dealer_id)])->lazyById(100) as $sale) {
            if (! $this->invoice($sale)) {
                continue;
            }
            $credit = $sale->document_type->value === 'credit_note';
            foreach ($sale->lines as $line) {
                $supplier = $line->part?->lastSupplier;
                $map = $export->settings_snapshot['part_franchises'] ?? [];
                yield [
                    'Dealer Code' => $export->settings_snapshot['dealer_code'], 'Dealer Name' => $export->settings_snapshot['dealer_name'],
                    'Invoice Type' => $credit ? 'Credit' : 'Invoice', 'Invoice number' => $this->invoice($sale),
                    'Invoice Date' => $sale->document_date->format('d/m/Y'), 'Sales Dept code' => 'Parts',
                    'Part Franchise' => $map[$line->part_code_snapshot] ?? '', 'Sales Channel Code' => 'RetailCounter',
                    'Part number' => $line->part_code_snapshot, 'Part Description' => $line->description_snapshot,
                    'Qty of Parts' => $this->money(($credit ? -1 : 1) * (float) $line->quantity), 'Part unit Price' => $line->unit_price_net,
                    '% Discount Applied' => $line->discount_rate, 'Total Invoice Price' => $this->money(($credit ? -1 : 1) * (float) $line->net_amount),
                    'Fiscal Month' => $sale->document_date->format('m'), 'Fiscal Year' => $sale->document_date->format('Y'),
                    'Account Code invoiced ' => $line->xero_code_snapshot ?? '',
                    'Last Supplier' => $supplier?->name ?: trim(($supplier?->first_name ?? '').' '.($supplier?->last_name ?? '')),
                ];
            }
        }
    }

    private function labour(GowanExport $export): Generator
    {
        foreach ($this->jobs($export)->lazyById(100) as $job) {
            if (! $this->invoice($job)) {
                continue;
            }
            foreach ($this->lines($job) as $line) {
                if (! in_array($line['type'], ['cost', 'labour'], true)) {
                    continue;
                }
                yield $this->base($export, $job) + [
                    'Sales Dept code' => 'Service', 'Sales Type' => $job->closedWorkCategory?->name ?? 'RetailCounter',
                    'Hours Sold' => $line['quantity'], 'Total Invoice Price' => $line['net'],
                    'Account Code invoiced ' => $line['account'], 'Labour Line Code' => $line['code'],
                ];
            }
        }
    }

    private function base(GowanExport $export, JobCard $job): array
    {
        $date = $job->financialDocument?->document_date ?? $job->date;

        return [
            'Dealer Code' => $export->settings_snapshot['dealer_code'], 'Dealer Name' => $export->settings_snapshot['dealer_name'],
            'Invoice Type' => 'Invoice', 'Invoice number' => $this->invoice($job), 'Invoice Date' => $date?->format('d/m/Y'),
            'Chassis' => $job->vehicle_vin ?? $job->chassis ?? $job->registration,
            'Reg No.' => $job->registration, 'Vehicle Franchise' => $job->make ?? $job->vehicle_make ?? '',
            'Sales Channel Code' => $job->closedWorkCategory?->name ?? 'RetailCounter',
            'Fiscal Month' => $date?->format('m'), 'Fiscal Year' => $date?->format('Y'),
            'Job Number' => $job->number, 'Job Date' => $job->date?->format('d/m/Y'), 'Vehicle Odometer' => $job->extra?->odometer ?? '',
            'JobNumber' => $job->number, 'JobDate' => $job->date?->format('d/m/Y'), 'VehicleOdometer' => $job->extra?->odometer ?? '',
            'FiscalMonth' => $date?->format('m'), 'FiscalYear' => $date?->format('Y'),
        ];
    }

    private function lines(JobCard $job): array
    {
        if ($job->financialDocument && (int) $job->financialDocument->dealer_id === (int) $job->dealer_id && $job->financialDocument->status === 'posted') {
            return $job->financialDocument->lines->map(fn ($l) => [
                'type' => $l->catalogue_item_type, 'item_id' => $l->catalogue_item_id, 'code' => $l->code_snapshot,
                'description' => $l->description_snapshot, 'quantity' => $l->quantity, 'unit' => $l->unit_amount_net,
                'discount' => ((float) $l->quantity * (float) $l->unit_amount_net) != 0 ? $this->money(100 * (float) $l->discount_amount / ((float) $l->quantity * (float) $l->unit_amount_net)) : '0.00', 'net' => $l->net_amount, 'account' => $l->xero_code_snapshot,
            ])->all();
        }

        return $job->jobCardLines->map(fn ($l) => [
            'type' => $l->item_type, 'item_id' => $l->item_id, 'code' => $l->code, 'description' => $l->description,
            'quantity' => $l->qty, 'unit' => $l->price, 'discount' => $l->discount,
            'net' => $l->net_amount_snapshot ?? $l->total, 'account' => $l->xero_code,
        ])->all();
    }

    private function invoice($source): ?string
    {
        $document = $source->financialDocument;
        if ($document && (int) $document->dealer_id === (int) $source->dealer_id && $document->status === 'posted') {
            $sync = XeroSync::query()->where('dealer_id', $source->dealer_id)->where('entity_type', 'document')
                ->where('entity_id', $document->id)->where('status', 'synced')->first();
            if ($sync) {
                return $sync->remote_number ?: (string) $document->number;
            }
            if ($document->xero_sync_status === 'synced' && filled($document->xero_id)) {
                return (string) $document->number;
            }
        }

        return filled($source->xero_id) ? (string) ($source->legacy_xero_reference ?: $source->xero_id) : null;
    }

    private function customers(GowanExport $export): Generator
    {
        foreach ($this->jobs($export)->lazyById(100) as $job) {
            $contact = $job->contact;
            if (! $contact || (int) $contact->dealer_id !== (int) $export->dealer_id) {
                continue;
            }
            $address = $contact->address ?? [];
            $consents = [];
            foreach ([
                'DealerMK' => 'dealer marketing', 'DealerSurvey' => 'dealer survey', 'ManufacturerMK' => 'manufacturing marketing',
                'ManufacturerSurvey' => 'manufacturer survey', 'DealerService' => 'dealer service', 'DealerCourtesy' => 'dealer courtesy',
                'DealerPromo' => 'dealer promo', 'SurveyAll' => 'dealer comms', 'ManufComms' => 'manufacturer comms',
            ] as $prefix => $key) {
                foreach (['Post' => 'post', 'Phone' => 'phone', 'Email' => 'email', 'SMS' => 'sms'] as $suffix => $channel) {
                    $consents[$prefix.$suffix] = ($contact->gdpr[$channel] ?? 'no') === 'yes' && ($contact->comms[$key] ?? 'no') === 'yes' ? 'Y' : 'N';
                }
            }
            yield [
                'Dealer' => $export->settings_snapshot['dealer_code'], 'TransType' => 'WS', 'FName' => $contact->first_name,
                'SName' => $contact->last_name, 'Company' => $contact->kind === 'company' ? $contact->name : '',
                'Address1' => $address['line_1'] ?? '', 'Address2' => $address['line_2'] ?? '',
                'Address3' => $address['town'] ?? '', 'Address4' => $address['county'] ?? '',
                'Mobile' => $contact->mobile, 'Tel' => $contact->phone_number, 'Email' => $contact->email, 'DMSCustNo' => $contact->id,
                'Make' => $job->make ?? $job->vehicle_make, 'Model' => $job->model ?? $job->vehicle_model,
                'VIN' => $job->vehicle_vin ?? $job->chassis, 'Reg' => $job->registration,
                'DateLastWork' => $job->date?->format('d/m/Y'), 'LastWorkDesc' => $job->jobCardLines->pluck('description')->filter()->implode('; '),
                'NextServiceDate' => $job->extra?->next_service?->format('d/m/Y'), 'Odometer' => $job->extra?->odometer,
                'InvoiceDate' => $job->date?->format('d/m/Y'), 'JobNumber' => $job->number,
                'JobDescription' => $job->jobCardLines->pluck('description')->filter()->implode('; '),
                'DoNotContact' => in_array('yes', $contact->gdpr ?? [], true) ? 'N' : 'Y',
            ] + $consents;
        }
    }

    private function time(GowanExport $export): Generator
    {
        [$start, $end] = $this->window($export);
        $breaks = BreakPeriod::query()->where('dealer_id', $export->dealer_id)->get()->groupBy('day');
        foreach (ScheduleTimeLog::query()->whereHas('jobCard', fn ($q) => $q->where('dealer_id', $export->dealer_id))->whereBetween('start', [$start, $end])
            ->whereNotNull('end')->with(['user', 'jobCard.financialDocument'])->lazyById(100) as $log) {
            $job = $log->jobCard;
            if (! $job || (int) $job->dealer_id !== (int) $export->dealer_id || ! $this->invoice($job) || $log->end->lessThanOrEqualTo($log->start)) {
                continue;
            }
            $on = $log->start->copy()->timezone(config('h2o.display_timezone'));
            $off = $log->end->copy()->timezone(config('h2o.display_timezone'));
            $breakHours = collect($breaks->get($on->dayOfWeekIso, []))->sum(function ($b): float {
                return max(0, strtotime('1970-01-01 '.$b->end_time) - strtotime('1970-01-01 '.$b->start_time)) / 3600;
            });
            $hours = $log->start->diffInSeconds($log->end) / 3600;
            yield [
                'Dealer Code' => $export->settings_snapshot['dealer_code'], 'Dealer Name' => $export->settings_snapshot['dealer_name'],
                'Chassis' => $job->vehicle_vin ?? $job->chassis ?? $job->registration, 'RegNo' => $job->registration, 'JobNo' => $job->number,
                'Activity' => 'W', 'Technician ID No' => $log->user_id,
                'TechnicianName' => (int) $log->user?->dealer_id === (int) $export->dealer_id ? $log->user?->name : '',
                'TechnicianRole' => (int) $log->user?->dealer_id === (int) $export->dealer_id ? $log->user?->operationalRole() : '',
                'DailyBreakHours' => $this->money($breakHours), 'Type' => 'T', 'Date' => $on->format('Ymd'),
                'TimeOn' => $on->format('H:i:s'), 'TimeOff' => $off->format('H:i:s'),
                'Prod' => $this->money($hours), 'NonProd' => '0.00', 'Total' => $this->money($hours),
            ];
        }
    }

    private function window(GowanExport $export): array
    {
        return [CarbonImmutable::parse($export->from_date->toDateString(), config('h2o.display_timezone'))->startOfDay()->utc(),
            CarbonImmutable::parse($export->to_date->toDateString(), config('h2o.display_timezone'))->endOfDay()->utc()];
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function cell($value): string
    {
        $value = str_replace("\0", '', (string) $value);

        return preg_match('/^[\s]*[=+@]|^[\s]*-(?!\d+(?:\.\d+)?$)/', $value) ? "'".$value : $value;
    }
}
