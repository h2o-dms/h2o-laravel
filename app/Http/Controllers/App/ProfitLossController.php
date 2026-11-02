<?php

namespace App\Http\Controllers\App;

use App\Analytics\DateRange;
use App\Analytics\ProfitLossStatement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\AnalyticsFilterRequest;
use App\Models\Report;
use App\Tenancy\DealerContext;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProfitLossController extends Controller
{
    public function index(
        AnalyticsFilterRequest $request,
        DealerContext $dealerContext,
        ProfitLossStatement $statements,
    ): Response {
        Gate::authorize('viewProfitAndLoss', Report::class);
        $filters = $request->filters();
        $range = DateRange::make($filters['from'] ?? null, $filters['to'] ?? null);

        return Inertia::render('App/ProfitLoss/Index', [
            'department' => $filters['department'] ?? 'all',
            'statement' => $statements->build($dealerContext->id(), $range),
            'export_url' => route('app.profit-loss.export', [
                'from' => $range->from->toDateString(),
                'to' => $range->to->toDateString(),
            ]),
        ]);
    }

    public function export(
        AnalyticsFilterRequest $request,
        DealerContext $dealerContext,
        ProfitLossStatement $statements,
    ): StreamedResponse {
        Gate::authorize('viewProfitAndLoss', Report::class);
        $filters = $request->filters();
        $range = DateRange::make($filters['from'] ?? null, $filters['to'] ?? null);
        $statement = $statements->build($dealerContext->id(), $range);
        $filename = "profit-loss-{$range->from->toDateString()}-{$range->to->toDateString()}.csv";

        return response()->streamDownload(function () use ($statement): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Section', 'Account', 'Total', 'Sales Department', 'Service Department', 'Row type']);
            foreach ($statement['sections'] as $section) {
                $this->writeRows($output, $section['label'], $section['rows']);
                fputcsv($output, [$section['label'], 'Total', $section['totals']['total'], $section['totals']['sales'], $section['totals']['service'], 'Total']);
            }
            foreach ($statement['activity'] as $activity) {
                fputcsv($output, [$activity['label'], $activity['description'], '', '', '', 'Note']);
                $this->writeRows($output, $activity['label'], $activity['rows'], reference: true);
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function writeRows($output, string $section, iterable $rows, string $parent = '', bool $reference = false): void
    {
        foreach ($rows as $row) {
            $label = $parent === '' ? $row['label'] : $parent.' > '.$row['label'];
            $subtotal = ! empty($row['children']);
            fputcsv($output, [$section, $label, $row['total'], $row['sales'], $row['service'],
                $reference ? 'Reference' : ($subtotal ? 'Subtotal' : 'Detail')]);
            if ($subtotal) {
                $this->writeRows($output, $section, $row['children'], $label, $reference);
            }
        }
    }
}
