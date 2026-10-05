<!doctype html>
<html><head><meta charset="utf-8"><style>
body { font-family: dejavusans; color: #0f172a; }
.dealer { color: #52636d; font-size: 13pt; border-bottom: 2px solid #1a7f91; padding-bottom: 8mm; }
h1 { font-size: 30pt; margin-bottom: 2mm; } .trim { font-size: 17pt; color: #52636d; }
.price { font-size: {{ $orientation === 'portrait' ? '64' : '72' }}pt; font-weight: bold; color: #155e75; text-align: center; margin: 12mm 0 0; }
.vat { text-align: center; font-size: 20pt; margin-bottom: 8mm; }
table { width: 100%; border-collapse: collapse; margin-top: 8mm; } td { padding: 3mm; border-bottom: 1px solid #e2e8f0; }
.features { font-size: 16pt; line-height: 1.8; margin: 6mm 0; } .footer { font-size: 12pt; margin-top: 6mm; color: #52636d; }
</style></head><body>
<div class="dealer">{{ $vehicle->dealer?->name }}</div>
<h1>{{ $title }}</h1><div class="trim">{{ $derivative }}</div>
<div class="price">{{ $price }}</div><div class="vat">{{ $price_including_vat }}</div>
<table>@foreach(array_chunk($specs, 2, true) as $row)<tr>@foreach($row as $label => $value)<td><strong>{{ $label }}</strong><br>{{ $value ?: '—' }}</td>@endforeach</tr>@endforeach</table>
<div class="features">@foreach($features as $feature)<div>✓ {{ $feature }}</div>@endforeach</div>
<div class="footer">{{ $vehicle->dealer?->contact_number }} · {{ $vehicle->dealer?->email }}<br>Stock #{{ $vehicle->stock_number }}</div>
</body></html>
