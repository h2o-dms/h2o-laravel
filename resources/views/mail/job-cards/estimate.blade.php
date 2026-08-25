<x-mail::message>
# Repair estimate #{{ $jobCard->number }}

{{ $introMessage ?: 'Please find the repair estimate for your vehicle below.' }}

**Vehicle:** {{ trim($jobCard->registration.' '.$jobCard->vehicle_make.' '.$jobCard->vehicle_model) }}

<x-mail::table>
| Description | Qty | Net | VAT |
| :-- | --: | --: | --: |
@foreach ($jobCard->jobCardLines as $line)
| {{ $line->additional_description ?: $line->description }} | {{ rtrim(rtrim($line->qty, '0'), '.') }} | {{ number_format((float) $line->total, 2) }} | {{ rtrim(rtrim($line->vat, '0'), '.') }}% |
@endforeach
</x-mail::table>

**Estimate total:** {{ $jobCard->dealer->currency ?: 'EUR' }} {{ number_format((float) $jobCard->total + $jobCard->jobCardLines->sum(fn ($line) => (float) $line->total * (float) $line->vat / 100), 2) }}

Thanks,<br>
{{ $jobCard->dealer->name }}
</x-mail::message>
