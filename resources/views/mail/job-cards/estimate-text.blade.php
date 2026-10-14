Repair estimate #{{ $jobCard->number }}

{!! \App\Mail\EmailMessage::plainText($introMessage ?: 'Please find the repair estimate for your vehicle below.') !!}

Vehicle: {!! trim($jobCard->registration.' '.$jobCard->vehicle_make.' '.$jobCard->vehicle_model) !!}
@foreach ($jobCard->jobCardLines as $line)
{!! $line->additional_description ?: $line->description !!} | Qty: {{ rtrim(rtrim($line->qty, '0'), '.') }} | Net: {{ number_format((float) $line->total, 2) }} | VAT: {{ rtrim(rtrim($line->vat, '0'), '.') }}%
@endforeach

Estimate total: {{ $jobCard->dealer->currency ?: 'EUR' }} {{ number_format((float) $jobCard->total + $jobCard->jobCardLines->sum(fn ($line) => (float) $line->total * (float) $line->vat / 100), 2) }}

Thanks,
{!! $jobCard->dealer->name !!}
