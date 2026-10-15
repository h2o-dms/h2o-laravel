<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report->title }}</title>
    <style>
        @page { size: landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #172033; font: 11px Arial, sans-serif; }
        header { display: flex; justify-content: space-between; gap: 20px; padding-bottom: 12px; border-bottom: 2px solid #086575; }
        h1 { margin: 0 0 4px; font-size: 20px; }
        p { margin: 0; color: #526071; }
        table { width: 100%; margin-top: 14px; border-collapse: collapse; }
        th, td { padding: 6px 7px; border: 1px solid #d9e0e7; text-align: left; vertical-align: top; }
        th { background: #eef8fa; font-size: 9px; text-transform: uppercase; }
        tr { break-inside: avoid; }
        .summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 12px; }
        .summary div { padding: 8px; border: 1px solid #d9e0e7; }
        .summary span { display: block; margin-bottom: 3px; color: #526071; font-size: 9px; text-transform: uppercase; }
        .summary strong { font-size: 14px; }
        .warning { margin-top: 10px; padding: 8px; border: 1px solid #f1c76b; background: #fff8e6; }
        .no-print { margin-bottom: 12px; padding: 8px 12px; border: 0; background: #086575; color: white; font-weight: bold; cursor: pointer; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Print or save as PDF</button>
    <header><div><h1>{{ $report->title }}</h1><p>{{ $report->description }}</p></div><div><strong>{{ $result['range']['label'] }}</strong><p>{{ $rows->count() }} rows printed</p></div></header>
    @if ($truncated)<div class="warning">This print view is limited to the first {{ number_format($result['row_limit']) }} rows. Wide reports have a lower limit. Use CSV to export more records.</div>@endif
    <p class="no-print">Long text is shortened for printing. CSV preserves the full text. CSV files are limited to 100,000 rows and include a warning when this limit is reached.</p>
    @if ($result['unmapped_fields'] || $result['unmapped_rules'])<div class="warning">Definition review required. Unmapped fields: {{ implode(', ', $result['unmapped_fields']) ?: 'none' }}. Unmapped rules: {{ implode(', ', $result['unmapped_rules']) ?: 'none' }}.</div>@endif
    @if ($result['summary'])<section class="summary">@foreach ($result['summary'] as $item)<div><span>{{ $item['label'] }}</span><strong>@if ($item['type'] === 'money'){{ $report->dealer?->currency === 'GBP' ? '£' : '€' }}{{ number_format($item['value'], 2) }}@elseif ($item['type'] === 'percentage'){{ number_format($item['value'], 2) }}%@elseif ($item['type'] === 'hours'){{ number_format($item['value'], 2) }} h @else{{ number_format($item['value'], 2) }}@endif</strong>@isset($item['percentage']) ({{ number_format($item['percentage'], 2) }}%) @endisset</div>@endforeach</section>@endif
    <table><thead><tr>@foreach ($result['columns'] as $column)<th>{{ $column['label'] }}</th>@endforeach</tr></thead><tbody>@forelse ($rows as $row)<tr>@foreach ($result['columns'] as $column)<td>{{ $row[$column['key']] ?? '—' }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($result['columns']) }}">No records match this report.</td></tr>@endforelse</tbody></table>
</body>
</html>
