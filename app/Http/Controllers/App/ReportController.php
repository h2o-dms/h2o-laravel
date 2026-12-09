<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\SaveReportRequest;
use App\ListViews\ListSorting;
use App\Models\Report;
use App\Models\ReportExport;
use App\Models\User;
use App\Reports\ReportCatalog;
use App\Reports\ReportRuleCatalog;
use App\Reports\ReportRunner;
use App\Reports\ReportSection;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

final class ReportController extends Controller
{
    public function index(Request $request, DealerContext $dealerContext): Response
    {
        Gate::authorize('viewAny', Report::class);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'section' => ['nullable', 'string'],
            'status' => ['nullable', 'in:active,inactive'],
            'page' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('reports')],
        ]);
        $reports = Report::query()->where('dealer_id', $dealerContext->id())->where('status', '!=', 'deleted')
            ->whereIn('section', array_column(ReportSection::options(), 'value'))
            ->with('creator:id,name')->latest('created_date')->get()
            ->filter(fn (Report $report): bool => Gate::allows('view', $report))
            ->when($validated['search'] ?? null, fn ($items, string $search) => $items->filter(fn (Report $report): bool => str_contains(mb_strtolower($report->title), mb_strtolower($search))))
            ->when($validated['status'] ?? null, fn ($items, string $status) => $items->where('status', $status))
            ->values();
        $categoryCounts = ['all' => $reports->count()] + $reports->countBy('section')->all();
        $reports = $reports->when($validated['section'] ?? null, fn ($items, $section) => $items->where('section', $section))->values();
        $reports = $reports->map(fn (Report $report): array => $this->data($report));
        if ($validated['sort'] ?? null) {
            [$column, $direction] = explode(':', $validated['sort']);
            $reports = $reports->sortBy($column, SORT_NATURAL | SORT_FLAG_CASE, $direction === 'desc')->values();
        }
        $page = max(1, (int) ($validated['page'] ?? 1));
        $paginator = new LengthAwarePaginator($reports->forPage($page, 25)->values(), $reports->count(), 25, $page, [
            'path' => $request->url(), 'query' => $request->query(),
        ]);

        return Inertia::render('App/Reports/Index', [
            'reports' => $paginator,
            'category_counts' => $categoryCounts,
            'filters' => $validated,
            'sections' => ReportSection::options(),
            'create_url' => route('app.reports.create'),
        ]);
    }

    public function create(
        Request $request,
        DealerContext $dealerContext,
        ReportCatalog $catalog,
        ReportRuleCatalog $ruleCatalog,
    ): Response {
        Gate::authorize('create', Report::class);
        $section = ReportSection::tryFrom((string) $request->query('section')) ?? ReportSection::SoldVehicles;

        return $this->form('create', null, $section, $dealerContext->id(), $catalog, $ruleCatalog);
    }

    public function store(SaveReportRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $report = Report::query()->create([
            'dealer_id' => $dealerContext->id(),
            'title' => $request->validated('title'),
            'description' => $request->validated('description') ?: null,
            'section' => $request->validated('section'),
            'created_date' => now('UTC'),
            'created_by' => $request->user()->name,
            'created_by_user_id' => $request->user()->getKey(),
            'status' => $request->validated('status'),
            'fields' => $request->validated('fields'),
            'rules' => $request->validated('rules', []),
            'share' => $request->validated('share', []),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->route('app.reports.show', $report)->with('status', 'Report created successfully.');
    }

    public function show(Request $request, int $report, ReportRunner $runner): Response
    {
        $report = $this->find($report);
        Gate::authorize('view', $report);
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
            'sort' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $result = $runner->run(
            $report,
            (int) ($validated['page'] ?? 1),
            (int) ($validated['per_page'] ?? 50),
            $validated['from'] ?? null,
            $validated['to'] ?? null,
            $validated['sort'] ?? null,
        );
        $definition = ReportExport::definitionFor($report, $validated['from'] ?? null, $validated['to'] ?? null, $result['range']['timezone'], $validated['sort'] ?? null);
        $export = ReportExport::query()->where('dealer_id', $report->dealer_id)->where('user_id', $request->user()->id)
            ->where('report_id', $report->id)->whereDate('from_date', $result['range']['from'])->whereDate('to_date', $result['range']['to'])
            ->where('expires_at', '>', now('UTC'))->latest()->lazy(50)
            ->first(fn (ReportExport $export): bool => $export->matchesDefinition($definition, $result['range']['from'], $result['range']['to']));
        $export?->expireStalled();

        return Inertia::render('App/Reports/Show', [
            'report' => $this->data($report),
            'result' => $result,
            'filters' => $validated,
            'csv_export' => $export ? ReportExportController::data($export) : null,
            'actions' => [
                'vrt17_url' => $report->section === ReportSection::StockNumber->value ? route('app.reports.vrt17', array_filter(['report' => $report->id, 'from' => $validated['from'] ?? null, 'to' => $validated['to'] ?? null])) : null,
                'edit_url' => Gate::allows('update', $report) ? route('app.reports.edit', $report) : null,
                'export_url' => route('app.reports.exports.store', array_filter(['report' => $report->getKey(),
                    'from' => $validated['from'] ?? null, 'to' => $validated['to'] ?? null, 'sort' => $validated['sort'] ?? null,
                ])),
                'print_url' => route('app.reports.print', array_filter(['report' => $report->getKey(),
                    'from' => $validated['from'] ?? null, 'to' => $validated['to'] ?? null, 'sort' => $validated['sort'] ?? null,
                ])),
            ],
        ]);
    }

    public function edit(int $report, ReportCatalog $catalog, ReportRuleCatalog $ruleCatalog): Response
    {
        $report = $this->find($report);
        Gate::authorize('update', $report);

        return $this->form(
            'edit',
            $report,
            ReportSection::from($report->section),
            (int) $report->dealer_id,
            $catalog,
            $ruleCatalog,
        );
    }

    public function update(SaveReportRequest $request, int $report): RedirectResponse
    {
        $report = $this->find($report);
        $report->update([
            'title' => $request->validated('title'),
            'description' => $request->validated('description') ?: null,
            'section' => $request->validated('section'),
            'status' => $request->validated('status'),
            'fields' => $this->preserveUnmappedFields($report, $request->validated('fields')),
            'rules' => $this->preserveUnmappedRules($report, $request->validated('rules', [])),
            'share' => $request->validated('share', []),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->route('app.reports.show', $report)->with('status', 'Report updated successfully.');
    }

    public function archive(int $report): RedirectResponse
    {
        $report = $this->find($report);
        Gate::authorize('delete', $report);
        $report->update(['status' => 'deleted', 'updated_at' => now('UTC')]);

        return redirect()->route('app.reports.index')->with('status', 'Report deleted.');
    }

    public function export(Request $request, int $report): RedirectResponse
    {
        $report = $this->find($report);
        Gate::authorize('view', $report);
        $validated = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'sort' => ['nullable', 'string', 'max:100']]);

        return redirect()->route('app.reports.show', ['report' => $report->id] + $validated)
            ->with('status', 'Use the CSV button to generate a file in the background.');
    }

    public function print(Request $request, int $report, ReportRunner $runner): View
    {
        $report = $this->find($report);
        Gate::authorize('view', $report);
        $validated = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'sort' => ['nullable', 'string', 'max:100']]);
        $result = $runner->export($report, $validated['from'] ?? null, $validated['to'] ?? null, maxRows: 5000, maxCells: 50000, sort: $validated['sort'] ?? null);
        $rows = $result['rows']->map(fn (array $row): array => array_map(
            fn ($value) => is_string($value) ? Str::limit($value, 2000) : $value,
            $row,
        ))->collect();

        return view('reports.print', [
            'report' => $report,
            'result' => $result,
            'rows' => $rows,
            'truncated' => $result['truncated'],
        ]);
    }

    private function find(int $id): Report
    {
        return Report::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($id);
    }

    private function form(
        string $mode,
        ?Report $report,
        ReportSection $section,
        int $dealerId,
        ReportCatalog $catalog,
        ReportRuleCatalog $ruleCatalog,
    ): Response {
        $fields = $ruleCatalog->decorate($section, $dealerId, $catalog->fields($section, $dealerId));
        $selected = $report
            ? collect((array) ($report->fields ?? []))->map(fn (mixed $field): ?string => $catalog->resolve($section, $dealerId, (string) $field)['key'] ?? null)->filter()->unique()->values()
            : collect();

        [$unmappedFields, $unmappedRules] = $report
            ? $this->unmappedDefinition($report, $catalog, $section)
            : [[], []];

        return Inertia::render('App/Reports/Form', [
            'mode' => $mode,
            'report' => $report ? [
                ...$this->data($report),
                'fields' => $selected,
                'rules' => $this->normalizedRules($report, $catalog, $section),
                'share' => collect((array) ($report->share ?? []))->map(fn (mixed $id): int => (int) $id)->values(),
                'unmapped_fields' => $unmappedFields,
                'unmapped_rules' => $unmappedRules,
            ] : null,
            'selected_section' => $section->value,
            'sections' => ReportSection::options(),
            'fields' => collect($fields)->groupBy('group')->map(fn ($items) => $items->map(fn (array $field): array => [
                'key' => $field['key'], 'label' => $field['label'], 'type' => $field['type'],
                'selectable' => $field['selectable'] ?? true,
                'filterable' => $field['filterable'],
                'rule_input' => $field['rule_input'],
                'rule_options' => $field['rule_options'],
                'rule_operators' => $field['rule_operators'],
            ])->values()),
            'users' => User::query()->where('dealer_id', $dealerId)->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'action' => $report ? route('app.reports.update', $report) : route('app.reports.store'),
        ]);
    }

    private function data(Report $report): array
    {
        return [
            'id' => (int) $report->getKey(), 'title' => $report->title, 'description' => $report->description,
            'section' => $report->section, 'section_label' => ReportSection::tryFrom($report->section)?->label() ?? ucfirst($report->section),
            'status' => $report->status, 'is_system' => (bool) $report->is_system,
            'created_by' => $report->creator?->name ?: (ctype_digit(trim((string) $report->created_by)) ? 'Unknown user' : $report->created_by),
            'created_date' => $report->created_date?->toDateString(),
            'url' => route('app.reports.show', $report),
            'edit_url' => Gate::allows('update', $report) ? route('app.reports.edit', $report) : null,
        ];
    }

    private function normalizedRules(Report $report, ReportCatalog $catalog, ReportSection $section): array
    {
        return collect((array) ($report->rules ?? []))->map(function (mixed $rule) use ($report, $catalog, $section): ?array {
            if (! is_array($rule)) {
                return null;
            }
            $field = $catalog->resolve($section, (int) $report->dealer_id, (string) ($rule['field'] ?? $rule['title'] ?? ''));
            if (! $field) {
                return null;
            }

            return ['field' => $field['key'], 'operator' => $rule['operator'] ?? $rule['option'] ?? '=', 'value' => $rule['value'] ?? '', 'boolean' => $rule['boolean'] ?? $rule['condition'] ?? 'and'];
        })->filter()->values()->all();
    }

    private function unmappedDefinition(Report $report, ReportCatalog $catalog, ReportSection $section): array
    {
        $fields = collect((array) ($report->fields ?? []))->filter(fn (mixed $field): bool => is_scalar($field) && ! $catalog->resolve($section, (int) $report->dealer_id, (string) $field))
            ->map(fn (mixed $field): string => (string) $field)->values()->all();
        $rules = collect((array) ($report->rules ?? []))->filter(function (mixed $rule) use ($report, $catalog, $section): bool {
            return is_array($rule) && ! $catalog->resolve(
                $section,
                (int) $report->dealer_id,
                (string) ($rule['field'] ?? $rule['title'] ?? ''),
            );
        })->map(fn (array $rule): string => (string) ($rule['field'] ?? $rule['title'] ?? 'Unknown rule'))->values()->all();

        return [$fields, $rules];
    }

    private function preserveUnmappedFields(Report $report, array $fields): array
    {
        $section = ReportSection::from($report->section);
        $catalog = app(ReportCatalog::class);
        $legacy = collect((array) ($report->fields ?? []))->filter(fn (mixed $field): bool => is_scalar($field) && ! $catalog->resolve($section, (int) $report->dealer_id, (string) $field));

        return collect($fields)->merge($legacy)->unique(fn (mixed $field): string => (string) $field)->values()->all();
    }

    private function preserveUnmappedRules(Report $report, array $rules): array
    {
        $section = ReportSection::from($report->section);
        $catalog = app(ReportCatalog::class);
        $legacy = collect((array) ($report->rules ?? []))->filter(function (mixed $rule) use ($report, $catalog, $section): bool {
            return is_array($rule) && ! $catalog->resolve(
                $section,
                (int) $report->dealer_id,
                (string) ($rule['field'] ?? $rule['title'] ?? ''),
            );
        });

        return collect($rules)->merge($legacy)->values()->all();
    }
}
