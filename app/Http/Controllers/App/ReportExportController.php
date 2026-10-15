<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportExport;
use App\Models\Report;
use App\Models\ReportExport;
use App\Models\User;
use App\Reports\ReportRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ReportExportController extends Controller
{
    public function store(Request $request, int $report, ReportRunner $runner): JsonResponse
    {
        $report = Report::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($report);
        Gate::authorize('view', $report);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $range = $runner->rangeFor($report, $data['from'] ?? null, $data['to'] ?? null);
        $definition = ['report' => $report->only(['id', 'dealer_id', 'title', 'description', 'section', 'fields', 'rules', 'share', 'is_system', 'created_by_user_id']),
            'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null, 'timezone' => $range->timezone];
        $export = DB::transaction(function () use ($request, $report, $range, $definition): ReportExport {
            User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $active = ReportExport::query()->where('user_id', $request->user()->id)->where('dealer_id', $report->dealer_id)
                ->whereIn('status', ['queued', 'processing'])->where('expires_at', '>', now('UTC'))->oldest()->first();
            $active?->expireStalled();
            if ($active && in_array($active->status, ['queued', 'processing'], true)) {
                if ($active->definition === $definition && $active->from_date->toDateString() === $range->from->toDateString() && $active->to_date->toDateString() === $range->to->toDateString()) {
                    return $active;
                }
                throw ValidationException::withMessages(['export' => 'You already have a CSV export in progress. Wait until it finishes before generating another file.']);
            }

            return ReportExport::query()->create([
                'id' => (string) Str::uuid(), 'dealer_id' => $report->dealer_id, 'user_id' => $request->user()->id, 'report_id' => $report->id,
                'definition' => $definition, 'from_date' => $range->from->toDateString(), 'to_date' => $range->to->toDateString(),
                'filename' => (Str::limit(Str::slug($report->title), 180, '') ?: 'report').'-'.$range->from->toDateString().'-'.$range->to->toDateString().'.csv',
                'expires_at' => now('UTC')->addDay(),
            ]);
        }, 3);
        if ($export->wasRecentlyCreated) {
            try {
                GenerateReportExport::dispatch($export->id);
            } catch (Throwable $exception) {
                $export->update(['status' => 'failed', 'finished_at' => now('UTC'), 'error' => 'The export queue is unavailable. Please try again shortly.']);
                report($exception);

                return response()->json(self::data($export), 503);
            }
        }

        return response()->json(self::data($export), 202);
    }

    public function show(Request $request, string $export): JsonResponse
    {
        $export = $this->find($request, $export);
        $export->expireStalled();

        return response()->json(self::data($export))->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, string $export): StreamedResponse
    {
        $export = $this->find($request, $export);
        abort_if($export->expires_at->isPast(), 410, 'This export has expired. Generate a new CSV file.');
        abort_unless($export->status === 'ready' && $export->path && Storage::disk('local')->exists($export->path), 404);

        return Storage::disk('local')->download($export->path, $export->filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function data(ReportExport $export): array
    {
        $status = $export->expires_at->isPast() ? 'expired' : $export->status;

        return ['id' => $export->id, 'status' => $status, 'processed_rows' => (int) $export->processed_rows,
            'total_rows' => $export->total_rows === null ? null : (int) $export->total_rows, 'truncated' => (bool) $export->truncated,
            'error' => $status === 'expired' ? 'This export has expired. Generate a new CSV file.' : $export->error,
            'created_at' => $export->created_at->toIso8601String(), 'finished_at' => $export->finished_at?->toIso8601String(),
            'expires_at' => $export->expires_at->toIso8601String(), 'status_url' => route('app.report-exports.show', $export->id),
            'download_url' => $status === 'ready' ? route('app.report-exports.download', $export->id) : null];
    }

    private function find(Request $request, string $id): ReportExport
    {
        $export = ReportExport::query()->where('dealer_id', $request->user()->dealer_id)->where('user_id', $request->user()->id)->findOrFail($id);
        $report = Report::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($export->report_id);
        Gate::authorize('view', $report);

        return $export;
    }
}
