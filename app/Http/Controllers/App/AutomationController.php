<?php

namespace App\Http\Controllers\App;

use App\Automations\AutomationCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Automations\SaveAutomationRequest;
use App\Jobs\RefreshWorkshopMessages;
use App\ListViews\ListingCounts;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\AutomationScheduledAction;
use App\Models\User;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class AutomationController extends Controller
{
    public function index(Request $request, DealerContext $dealerContext, AutomationCatalog $catalog): Response
    {
        Gate::authorize('viewAny', Automation::class);
        $validated = $request->validate([
            'section' => ['nullable', 'in:stock,workshop scheduler'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);
        $automations = Automation::query()->where('dealer_id', $dealerContext->id())
            ->where('status', '!=', 'deleted')->with('latestRun')
            ->when($validated['section'] ?? null, fn ($query, string $section) => $query->where('section', $section))
            ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderByRaw("status = 'active' desc")->orderBy('section')->orderBy('title')->get();

        return Inertia::render('App/Automations/Index', [
            'category_counts' => ListingCounts::group(Automation::query()->forDealer($dealerContext->id())->where('status', '!=', 'deleted')->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status)), 'section'),
            'automations' => $automations->map(fn (Automation $automation): array => $this->data($automation)),
            'sections' => $catalog->sections(),
            'filters' => $validated,
            'create_url' => route('app.automations.create'),
        ]);
    }

    public function create(Request $request, DealerContext $dealerContext, AutomationCatalog $catalog): Response
    {
        Gate::authorize('create', Automation::class);
        $section = in_array($request->query('section'), ['stock', 'workshop scheduler'], true)
            ? (string) $request->query('section')
            : 'stock';

        return $this->form('create', null, $section, $dealerContext->id(), $catalog);
    }

    public function store(SaveAutomationRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $automation = Automation::query()->create([
            'dealer_id' => $dealerContext->id(),
            'created_by_user_id' => $request->user()->getKey(),
            'title' => $request->validated('title'),
            'section' => $request->validated('section'),
            'status' => $request->validated('status'),
            'rules' => $request->validated('rules', []),
            'actions' => $request->validated('actions', []),
        ]);

        $this->refreshWorkshopSchedule($automation, $request->user());

        return redirect()->route('app.automations.edit', $automation)->with('status', 'Automation created successfully.');
    }

    public function edit(int $automation, AutomationCatalog $catalog): Response
    {
        $automation = $this->find($automation);
        Gate::authorize('update', $automation);

        return $this->form('edit', $automation, $automation->section, (int) $automation->dealer_id, $catalog);
    }

    public function update(SaveAutomationRequest $request, int $automation, AutomationCatalog $catalog): RedirectResponse
    {
        $automation = $this->find($automation);
        Gate::authorize('update', $automation);
        $automation->update([
            'title' => $request->validated('title'),
            'section' => $request->validated('section'),
            'status' => $request->validated('status'),
            'rules' => $this->preserveUnknown($automation, $request->validated('rules', []), 'rules', $catalog),
            'actions' => $this->preserveUnknown($automation, $request->validated('actions', []), 'actions', $catalog),
        ]);

        if ($automation->wasChanged(['actions', 'rules', 'status'])) {
            $this->refreshWorkshopSchedule($automation, $request->user());
        }

        return back()->with('status', 'Automation updated successfully.');
    }

    public function archive(int $automation): RedirectResponse
    {
        $automation = $this->find($automation);
        Gate::authorize('delete', $automation);
        $automation->update(['status' => 'deleted']);
        $this->refreshWorkshopSchedule($automation, request()->user());

        return redirect()->route('app.automations.index')->with('status', 'Automation deleted.');
    }

    private function refreshWorkshopSchedule(Automation $automation, User $actor): void
    {
        if ($automation->section !== 'workshop scheduler') {
            return;
        }

        if ($automation->status !== 'active') {
            AutomationScheduledAction::query()->forDealer($automation->dealer_id)->where('automation_id', $automation->id)
                ->where('status', 'pending')->update(['status' => 'cancelled', 'last_error' => 'The automation is no longer active.']);

            return;
        }

        RefreshWorkshopMessages::dispatch($automation->dealer_id, $automation->id, $actor->id);
    }

    private function find(int $id): Automation
    {
        return Automation::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($id);
    }

    private function form(string $mode, ?Automation $automation, string $section, int $dealerId, AutomationCatalog $catalog): Response
    {
        $rules = $catalog->rules($section, $dealerId);
        $actions = $catalog->actions($section, $dealerId);
        $ruleTitles = collect($rules)->pluck('title');
        $actionTitles = collect($actions)->pluck('title');
        $rawRules = collect((array) ($automation?->rules ?? []));
        $rawActions = collect((array) ($automation?->actions ?? []));

        return Inertia::render('App/Automations/Form', [
            'mode' => $mode,
            'automation' => $automation ? [
                ...$this->data($automation),
                'rules' => $rawRules->filter(fn (mixed $rule): bool => is_array($rule) && $ruleTitles->contains($rule['title'] ?? null))->values(),
                'actions' => $rawActions->filter(fn (mixed $action): bool => is_array($action) && $actionTitles->contains($action['title'] ?? null))->values(),
                'unmapped_rules' => $rawRules->filter(fn (mixed $rule): bool => ! is_array($rule) || ! $ruleTitles->contains($rule['title'] ?? null))
                    ->map(fn (mixed $rule): string => is_array($rule) ? (string) ($rule['title'] ?? 'Untitled rule') : 'Invalid rule')->values(),
                'unmapped_actions' => $rawActions->filter(fn (mixed $action): bool => ! is_array($action) || ! $actionTitles->contains($action['title'] ?? null))
                    ->map(fn (mixed $action): string => is_array($action) ? (string) ($action['title'] ?? 'Untitled action') : 'Invalid action')->values(),
            ] : null,
            'selected_section' => $section,
            'sections' => $catalog->sections(),
            'rule_definitions' => $rules,
            'action_definitions' => $actions,
            'recent_runs' => $automation ? AutomationRun::query()->where('automation_id', $automation->getKey())
                ->latest()->limit(20)->get()->map(fn (AutomationRun $run): array => [
                    'id' => (int) $run->getKey(),
                    'trigger' => $run->trigger,
                    'subject_type' => $run->subject_type,
                    'subject_id' => $run->subject_id,
                    'matched' => (bool) $run->matched,
                    'status' => $run->status,
                    'error' => $run->error,
                    'created_at' => $run->created_at?->toIso8601String(),
                ]) : [],
            'action' => $automation ? route('app.automations.update', $automation) : route('app.automations.store'),
        ]);
    }

    private function data(Automation $automation): array
    {
        return [
            'id' => (int) $automation->getKey(),
            'title' => $automation->title,
            'section' => $automation->section,
            'section_label' => ucwords($automation->section),
            'status' => $automation->status,
            'rules_count' => count((array) ($automation->rules ?? [])),
            'actions_count' => count((array) ($automation->actions ?? [])),
            'last_run_at' => $automation->last_run_at?->toIso8601String(),
            'last_error' => $automation->last_error,
            'last_run_status' => $automation->latestRun?->status,
            'edit_url' => route('app.automations.edit', $automation),
            'delete_url' => route('app.automations.archive', $automation),
        ];
    }

    private function preserveUnknown(Automation $automation, array $submitted, string $kind, AutomationCatalog $catalog): array
    {
        $known = collect($kind === 'rules'
            ? $catalog->rules($automation->section, (int) $automation->dealer_id)
            : $catalog->actions($automation->section, (int) $automation->dealer_id))->pluck('title');
        $legacy = collect((array) $automation->{$kind})->filter(fn (mixed $item): bool => ! is_array($item) || ! $known->contains($item['title'] ?? null));

        return collect($submitted)->merge($legacy)->values()->all();
    }
}
