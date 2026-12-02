<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leads\LeadIndexRequest;
use App\Leads\LeadStatus;
use App\Leads\Queries\LeadIndexQuery;
use App\Leads\SalespersonOptions;
use App\Models\Dealer;
use App\Models\Lead;
use App\Models\LeadPipeline;
use App\Tenancy\DealerContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class LeadBoardController extends Controller
{
    public function index(LeadIndexRequest $request, LeadIndexQuery $leads, DealerContext $context, SalespersonOptions $salespeople): Response
    {
        $request->validate(['mine' => 'sometimes|boolean', 'limits' => 'sometimes|array', 'limits.*' => 'integer|min:10|max:5000']);
        $filters = $request->filters();
        $filters['mine'] = $request->boolean('mine');
        $filters['limits'] = $request->input('limits', []);
        $boards = collect(LeadStatus::cases())->filter(fn (LeadStatus $board) => in_array($filters['status'], ['all', $board->value], true));
        $query = $leads->query([
            ...$filters, 'status' => 'all',
            'salesperson_ids' => $filters['mine'] ? [$request->user()->id] : $filters['salesperson_ids'],
        ])->reorder()->orderBy('pipeline_order')->orderByDesc('id')->with([
            'leadVehicles' => fn ($query) => $query->where('dealer_id', $context->id())->where('status', 'active')->latest('saved')->orderByDesc('id')->limit(1),
            'notes' => fn ($query) => $query->where('dealer_id', $context->id())->where('status', 'active')->latest('created_at')->orderByDesc('id')->limit(1),
        ]);

        return Inertia::render('App/Leads/Board', [
            'filters' => $filters,
            'can_manage_pipelines' => Gate::allows('managePipelines', Lead::class),
            'statuses' => LeadStatus::options(),
            'salespeople' => $salespeople->forDealer($context->id()),
            'boards' => $boards->map(function (LeadStatus $board) use ($context, $query, $filters): array {
                $stages = LeadPipeline::query()->forBoard($context->id(), $board->value)->get();
                $fallback = ($stages->firstWhere('is_default', true) ?? $stages->first())?->id;
                $columns = $stages->isEmpty() ? collect([new LeadPipeline(['name' => 'Unassigned'])]) : $stages;

                return [
                    'value' => $board->value, 'label' => $board->label(),
                    'columns' => $columns->map(function (LeadPipeline $stage) use ($query, $board, $filters, $fallback, $stages): array {
                        $cards = (clone $query)->where('status', $board->value);
                        if ($stage->id !== null) {
                            $cards->where(function (Builder $query) use ($stage, $fallback, $stages): void {
                                $query->where('pipeline_id', $stage->id);
                                if ($stage->id === $fallback) {
                                    $query->orWhereNull('pipeline_id')->orWhereNotIn('pipeline_id', $stages->modelKeys());
                                }
                            });
                        }

                        return [
                            'id' => $stage->id, 'name' => $stage->name, 'colour' => $stage->colour, 'is_default' => (bool) $stage->is_default,
                            'total' => (clone $cards)->count(),
                            'cards' => $cards->limit($filters['limits'][$stage->id ?? $board->value] ?? 10)->get()->map(fn (Lead $lead): array => [
                                'id' => $lead->id, 'name' => trim($lead->first_name.' '.$lead->last_name), 'phone' => $lead->mobile_number ?: $lead->phone_number,
                                'salesperson' => $lead->salesperson?->name, 'registration' => $lead->leadVehicles->first()?->registration,
                                'note_preview' => str((string) $lead->notes->first()?->content)->limit(240)->toString(),
                                'date' => $lead->created_date?->toDateString(), 'url' => route('app.leads.show', $lead), 'has_contact' => (bool) $lead->customer_id,
                            ]),
                        ];
                    }),
                ];
            })->values(),
        ]);
    }

    public function move(Request $request, DealerContext $context, int $lead): RedirectResponse
    {
        $data = $request->validate(['pipeline_id' => 'required|integer|min:1', 'before_id' => 'nullable|integer|min:1']);
        DB::transaction(function () use ($context, $lead, $data): void {
            $dealerId = $context->id();
            Dealer::query()->lockForUpdate()->findOrFail($dealerId);
            $record = Lead::query()->forDealer($dealerId)->lockForUpdate()->findOrFail($lead);
            Gate::authorize('view', $record);

            $stages = LeadPipeline::query()->forBoard($dealerId, $record->status)->get();
            $target = $stages->find($data['pipeline_id']);
            if (! $target) {
                throw ValidationException::withMessages(['pipeline_id' => 'Choose a pipeline on the same board for this dealer.']);
            }
            $fallback = ($stages->firstWhere('is_default', true) ?? $stages->first())?->id;
            $cards = Lead::query()->forDealer($dealerId)->where('status', $record->status)->whereKeyNot($record->id)
                ->where(function (Builder $query) use ($target, $fallback, $stages): void {
                    $query->where('pipeline_id', $target->id);
                    if ($target->id === $fallback) {
                        $query->orWhereNull('pipeline_id')->orWhereNotIn('pipeline_id', $stages->modelKeys());
                    }
                })
                ->orderBy('pipeline_order')->orderByDesc('id')->lockForUpdate()->get();
            $position = $cards->search(fn (Lead $card) => $card->id === (int) ($data['before_id'] ?? 0));
            $cards->splice($position === false ? $cards->count() : $position, 0, [$record]);
            foreach ($cards as $position => $card) {
                $card->update(['pipeline_id' => $target->id, 'pipeline_order' => $position + 1]);
            }
        }, 3);

        return back();
    }

    public function saveStage(Request $request, DealerContext $context, ?int $stage = null): RedirectResponse
    {
        Gate::authorize('managePipelines', Lead::class);
        $data = $request->validate([
            'board' => ['required', Rule::enum(LeadStatus::class)], 'name' => 'required|string|max:100',
            'colour' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/', 'is_default' => 'required|boolean',
        ]);
        DB::transaction(function () use ($request, $context, $stage, $data): void {
            $dealerId = $context->id();
            Dealer::query()->lockForUpdate()->findOrFail($dealerId);
            $pipelines = LeadPipeline::query()->forDealer($dealerId);
            $record = $stage ? (clone $pipelines)->where('status', 'active')->findOrFail($stage)
                : new LeadPipeline(['dealer_id' => $dealerId, 'user_id' => $request->user()->id, 'status' => 'active', 'job_status' => 'active']);
            $board = LeadPipeline::query()->forBoard($dealerId, $data['board']);
            if ($record->board !== $data['board']) {
                if ($record->exists && Lead::query()->forDealer($dealerId)->where('pipeline_id', $stage)->exists()) {
                    throw ValidationException::withMessages(['board' => 'Move the leads in this pipeline before changing its board.']);
                }
                $record->display_order = 1 + (int) (clone $board)->reorder()->max('display_order');
            }
            if ($data['is_default']) {
                (clone $board)->reorder()->update(['is_default' => false]);
            }
            $record->fill($data)->save();
            if ($data['is_default']) {
                Lead::query()->forDealer($dealerId)->where('status', $record->board)
                    ->where(fn (Builder $query) => $query->whereNull('pipeline_id')
                        ->orWhereNotIn('pipeline_id', $board->reorder()->select('id')))
                    ->update(['pipeline_id' => $record->id, 'pipeline_order' => 0]);
            }
        }, 3);

        return back()->with('status', 'Lead pipeline saved.');
    }

    public function deleteStage(DealerContext $context, int $stage): RedirectResponse
    {
        Gate::authorize('managePipelines', Lead::class);
        DB::transaction(function () use ($context, $stage): void {
            $dealerId = $context->id();
            Dealer::query()->lockForUpdate()->findOrFail($dealerId);
            $pipeline = LeadPipeline::query()->forDealer($dealerId)->where('status', 'active')->findOrFail($stage);
            $pipeline->update(['status' => 'deleted', 'is_default' => false]);
            $stages = LeadPipeline::query()->forBoard($dealerId, $pipeline->board)->get();
            $fallback = $stages->firstWhere('is_default', true) ?? $stages->first();
            $leads = Lead::query()->forDealer($dealerId)->where('pipeline_id', $stage);
            (clone $leads)->where('status', $pipeline->board)->update(['pipeline_id' => $fallback?->id, 'pipeline_order' => 0]);
            $leads->where('status', '!=', $pipeline->board)->update(['pipeline_id' => null, 'pipeline_order' => 0]);
        }, 3);

        return back()->with('status', 'Lead pipeline deleted.');
    }

    public function reorder(Request $request, DealerContext $context): RedirectResponse
    {
        Gate::authorize('managePipelines', Lead::class);
        $data = $request->validate([
            'board' => ['required', Rule::enum(LeadStatus::class)], 'ids' => 'required|array', 'ids.*' => 'required|integer|distinct',
        ]);
        DB::transaction(function () use ($context, $data): void {
            $dealerId = $context->id();
            Dealer::query()->lockForUpdate()->findOrFail($dealerId);
            $stages = LeadPipeline::query()->forBoard($dealerId, $data['board'])->get()->keyBy('id');
            $ids = array_values($data['ids']);
            if (count($ids) !== $stages->count() || array_diff($ids, $stages->keys()->all())) {
                throw ValidationException::withMessages(['ids' => 'Refresh the board and try again.']);
            }
            foreach ($ids as $index => $id) {
                $stages[$id]->update(['display_order' => $index + 1]);
            }
        }, 3);

        return back();
    }
}
