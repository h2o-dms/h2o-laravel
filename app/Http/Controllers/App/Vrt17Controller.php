<?php

namespace App\Http\Controllers\App;

use App\Documents\Vrt17Pdf;
use App\Exports\ExcelDownload;
use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\Report;
use App\Reports\ReportSection;
use App\Reports\Vrt17Data;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class Vrt17Controller extends Controller
{
    public function show(Request $request, int $report, Vrt17Data $vrt)
    {
        $source = Report::query()->forCurrentDealer()->where('section', ReportSection::StockNumber->value)->where('status', '!=', 'deleted')->findOrFail($report);
        Gate::authorize('view', $source);
        $dealer = Dealer::query()->findOrFail($source->dealer_id);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'tan' => ['nullable', 'string', 'max:15'], 'format' => ['nullable', 'in:pdf,xlsx']]);
        $result = $vrt->forReport($source, $data['from'] ?? null, $data['to'] ?? null);
        $tan = trim($data['tan'] ?? $dealer->tan ?? '');
        if ($request->query('format') === 'pdf') {
            validator(['tan' => $tan], ['tan' => ['required', 'string', 'max:15']])->validate();

            return response(app(Vrt17Pdf::class)->render($dealer, $tan, $result), 200, ['Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="vrt17-'.$source->id.'-'.$result['range']['to'].'.pdf"', 'Cache-Control' => 'private, no-store']);
        }
        if ($request->query('format') === 'xlsx') {
            $sheets = ['Summary' => [['Dealer', 'TAN', 'Period start', 'Period end', ...array_keys($result['counts'])],
                [$dealer->name, $tan, $result['range']['from'], $result['range']['to'], ...array_values($result['counts'])]]];
            foreach ($result['groups'] as $title => $rows) {
                $sheets[$title] = [Vrt17Data::headers(), ...array_map(Vrt17Data::row(...), $rows)];
            }

            return ExcelDownload::response('vrt17-'.$source->id.'-'.$result['range']['to'].'.xlsx', $sheets);
        }

        return Inertia::render('App/Reports/Vrt17', ['report' => ['id' => $source->id, 'title' => $source->title], 'tan' => $tan, 'data' => $result]);
    }
}
