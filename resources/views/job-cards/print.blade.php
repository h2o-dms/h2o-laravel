<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $estimate ? 'Estimate' : 'Job Card' }} #{{ $jobCard->number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #17242a; background: #eef3f4; font-family: Arial, Helvetica, sans-serif; }
        .toolbar { position: sticky; top: 0; display: flex; justify-content: flex-end; padding: 12px 24px; background: #fff; border-bottom: 1px solid #d7e0e2; }
        button { border: 0; border-radius: 6px; padding: 10px 16px; color: #fff; background: #086575; font-weight: 700; cursor: pointer; }
        main { width: 210mm; min-height: 297mm; margin: 20px auto; padding: 16mm; background: #fff; box-shadow: 0 8px 30px rgba(19, 42, 48, .12); }
        header { display: flex; justify-content: space-between; gap: 20px; padding-bottom: 8mm; border-bottom: 3px solid #086575; }
        h1 { margin: 0; font-size: 26px; } h2 { margin: 7mm 0 3mm; font-size: 15px; color: #04333b; }
        .dealer { font-size: 22px; font-weight: 800; color: #04333b; } .meta { text-align: right; line-height: 1.6; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 5mm; margin-top: 7mm; }
        .box { padding: 4mm; border: 1px solid #d7e0e2; font-size: 12px; line-height: 1.6; }
        table { width: 100%; border-collapse: collapse; } th { padding: 9px; color: #fff; background: #04333b; font-size: 10px; text-align: left; } td { padding: 9px; border-bottom: 1px solid #d7e0e2; font-size: 10px; vertical-align: top; }
        .number { text-align: right; white-space: nowrap; } .notes { white-space: pre-wrap; } .total { margin-left: auto; width: 70mm; padding: 5mm; background: #f4f7f8; text-align: right; font-size: 15px; font-weight: 800; }
        @media print { body { background: #fff; } .toolbar { display: none; } main { width: auto; min-height: auto; margin: 0; box-shadow: none; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print / Save PDF</button></div>
    <main>
        <header><div class="dealer">{{ $dealer->name }}</div><div class="meta"><h1>{{ $estimate ? 'REPAIR ESTIMATE' : 'JOB CARD' }}</h1><strong>#{{ $jobCard->number }}</strong><br>{{ $jobCard->date?->setTimezone(config('h2o.display_timezone'))->format('d/m/Y H:i') }}</div></header>
        <section class="grid">
            <div class="box"><strong>Vehicle</strong><br>{{ $jobCard->registration }}<br>{{ trim($jobCard->vehicle_make.' '.$jobCard->vehicle_model.' '.$jobCard->vehicle_trim) }}<br>VIN: {{ $jobCard->vehicle_vin ?: 'Not recorded' }}</div>
            <div class="box"><strong>Customer</strong><br>{{ $jobCard->contact_name ?: 'Stock vehicle' }}<br>{{ $jobCard->contact_email }}<br>{{ $jobCard->contact_phone }}</div>
        </section>
        @unless ($estimate)
            <h2>Reported faults and instructions</h2>
            <div class="box notes">@foreach ($jobCard->jobCardFaults as $fault)• {{ $fault->description }}
@endforeach
{{ $jobCard->extra?->instructions }}</div>
        @endunless
        <h2>{{ $estimate ? 'Estimate lines' : 'Parts and labour' }}</h2>
        <table><thead><tr><th>Description</th><th class="number">Qty</th>@if($estimate)<th class="number">Unit</th><th class="number">VAT</th><th class="number">Net</th>@endif</tr></thead><tbody>
        @foreach ($jobCard->jobCardLines as $line)<tr><td><strong>{{ $line->description }}</strong><br>{{ $line->additional_description }}</td><td class="number">{{ rtrim(rtrim($line->qty, '0'), '.') }}</td>@if($estimate)<td class="number">{{ number_format((float) $line->price, 2) }}</td><td class="number">{{ rtrim(rtrim($line->vat, '0'), '.') }}%</td><td class="number">{{ number_format((float) $line->total, 2) }}</td>@endif</tr>@endforeach
        </tbody></table>
        @if($estimate)<div class="total">Total: {{ $dealer->currency ?: 'EUR' }} {{ number_format((float) $jobCard->total + $jobCard->jobCardLines->sum(fn ($line) => (float) $line->total * (float) $line->vat / 100), 2) }}</div>@endif
        @unless($estimate)<h2>Technician notes</h2><div class="box" style="min-height:35mm"></div>@endunless
    </main>
</body>
</html>
