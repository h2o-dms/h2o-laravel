<style>body {font-family:dejavusans;font-size:9pt;color:#17212b;} table{width:100%;border-collapse:collapse;} th,td{border:1px solid #ccd3da;padding:2mm;text-align:left;} th{background:#edf2f6;} h1{font-size:16pt;}</style>
<h1>VRT17 — {{ $title }}</h1><p>{{ $range['label'] }} · {{ count($rows) }} vehicles</p>
<table><thead><tr>@foreach(\App\Reports\Vrt17Data::headers() as $header)<th>{{ $header }}</th>@endforeach</tr></thead><tbody>
@forelse($rows as $row)<tr>@foreach(\App\Reports\Vrt17Data::row($row) as $value)<td>{{ $value }}</td>@endforeach</tr>@empty<tr><td colspan="9">No vehicles in this section.</td></tr>@endforelse
</tbody></table>
