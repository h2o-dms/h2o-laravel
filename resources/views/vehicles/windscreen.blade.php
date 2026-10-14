<!doctype html>
<html><head><meta charset="utf-8"><style>
body { font-family: dejavusans; color: #0f172a; }
.dealer { color: #52636d; font-size: 13pt; border-bottom: 2px solid #1a7f91; padding-bottom: 8mm; }
h1 { font-size: 25pt; margin-bottom: 2mm; } .trim { font-size: 15pt; color: #52636d; }
.price { font-size: {{ $orientation === 'portrait' ? '46' : '64' }}pt; font-weight: bold; color: #155e75; text-align: center; margin: 5mm 0 0; }
.vat { text-align: center; font-size: 20pt; margin-bottom: 8mm; }
table { width: 100%; border-collapse: collapse; margin-top: 4mm; } td { padding: 2mm; border-bottom: 1px solid #e2e8f0; }
.features { font-size: 12pt; line-height: 1.4; margin: 3mm 0; } .footer { font-size: 10pt; margin-top: 4mm; color: #52636d; }
.finance { font-size: 11pt; margin-top: 4mm; padding: 3mm; background: #f1f5f9; } .photo { text-align: center; margin: 3mm 0; } .photo img { max-width: 150mm; max-height: 60mm; }
</style></head><body>
<div class="dealer">{{ $vehicle->dealer?->name }}</div>
<h1>{{ $title }}</h1><div class="trim">{{ $derivative }}</div>
@if($photo)<div class="photo"><img src="{{ $photo }}" alt="Vehicle photograph"></div>@endif
<div class="price">{{ $price }}</div><div class="vat">{{ $price_including_vat }}</div>
<table>@foreach(array_chunk($specs, 2, true) as $row)<tr>@foreach($row as $label => $value)<td><strong>{{ $label }}</strong><br>{{ $value ?: '—' }}</td>@endforeach</tr>@endforeach</table>
<div class="features">@foreach($features as $feature)<div>✓ {{ $feature }}</div>@endforeach</div>
@if($finance['payments'])<div class="finance"><strong>{{ $finance['apr_name'] }}</strong> · Deposit {{ $currency }}{{ number_format($finance['deposit'], 2) }}<br>@foreach($finance['payments'] as $term => $payment)<span>{{ ucfirst($term) }}: <strong>{{ $currency }}{{ number_format($payment, 2) }} / month</strong></span>@if(!$loop->last) &nbsp; · &nbsp; @endif @endforeach</div>@endif
<div class="footer">{{ $vehicle->dealer?->contact_number }} · {{ $vehicle->dealer?->email }}<br>Stock #{{ $vehicle->stock_number }}</div>
</body></html>
