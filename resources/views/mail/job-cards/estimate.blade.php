<!doctype html>
<html lang="en"><head><meta charset="utf-8"></head>
<body style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5;color:#1e293b">
<h1 style="font-size:22px">Repair estimate #{{ $jobCard->number }}</h1>
{!! \App\Mail\EmailMessage::html($introMessage ?: 'Please find the repair estimate for your vehicle below.') !!}
<p><strong>Vehicle:</strong> {{ trim($jobCard->registration.' '.$jobCard->vehicle_make.' '.$jobCard->vehicle_model) }}</p>
<table style="width:100%;border-collapse:collapse" cellpadding="8">
<thead><tr style="background:#f1f5f9;text-align:left"><th>Description</th><th>Qty</th><th>Net</th><th>VAT</th></tr></thead>
<tbody>
@foreach ($jobCard->jobCardLines as $line)
<tr style="border-bottom:1px solid #e2e8f0"><td>{{ $line->additional_description ?: $line->description }}</td><td>{{ rtrim(rtrim($line->qty, '0'), '.') }}</td><td>{{ number_format((float) $line->total, 2) }}</td><td>{{ rtrim(rtrim($line->vat, '0'), '.') }}%</td></tr>
@endforeach
</tbody></table>
<p><strong>Estimate total:</strong> {{ $jobCard->dealer->currency ?: 'EUR' }} {{ number_format((float) $jobCard->total + $jobCard->jobCardLines->sum(fn ($line) => (float) $line->total * (float) $line->vat / 100), 2) }}</p>
<p>Thanks,<br>{{ $jobCard->dealer->name }}</p>
</body></html>
