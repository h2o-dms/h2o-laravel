<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\JobCards\SaveJobCardRequest;
use App\JobCards\JobCardTemplateData;
use App\Models\Cost;
use App\Models\JobCard;
use App\Models\JobCardTemplate;
use App\Models\Part;
use App\Models\VatType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class JobCardTemplateController extends Controller
{
    public function index()
    {
        $this->manage();

        return Inertia::render('App/JobCardTemplates/Index', ['templates' => JobCardTemplate::query()->forCurrentDealer()->where('status', '!=', 'deleted')->orderBy('title')->get()->map(fn ($template) => JobCardTemplateData::forForm($template)),
            'items' => collect([Cost::class => 'cost', Part::class => 'part'])->flatMap(fn ($type, $class) => $class::query()->forCurrentDealer()->where('status', 'active')->orderBy('id')->limit(2000)->get()->map(fn ($item) => ['id' => $item->id, 'type' => $type, 'label' => trim($item->code.' '.($item->name ?: $item->description))]))->values()]);
    }

    public function show(int $template)
    {
        Gate::authorize('create', JobCard::class);

        return JobCardTemplateData::forForm(JobCardTemplate::query()->forCurrentDealer()->where('status', 'active')->findOrFail($template));
    }

    public function store(Request $request, ?int $template = null)
    {
        $this->manage();
        $rules = (new SaveJobCardRequest)->rules();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'status' => ['required', 'in:active,inactive'],
            ...collect($rules)->filter(fn ($rule, $key) => $key === 'lines' || str_starts_with($key, 'lines.') || $key === 'faults' || str_starts_with($key, 'faults.'))->all(),
        ]);
        foreach ($data['lines'] ?? [] as $index => $line) {
            $class = $line['item_type'] === 'part' ? Part::class : Cost::class;
            if (! $class::query()->forCurrentDealer()->where('status', 'active')->whereKey($line['item_id'])->exists()) {
                throw ValidationException::withMessages(["lines.$index.item_id" => 'Choose an active item in this dealer.']);
            }
            if (! empty($line['vat_type_id']) && ! VatType::query()->forCurrentDealer()->where('status', 'active')->whereKey($line['vat_type_id'])->exists()) {
                throw ValidationException::withMessages(["lines.$index.vat_type_id" => 'Choose an active VAT type in this dealer.']);
            }
        }
        $model = $template ? JobCardTemplate::query()->forCurrentDealer()->findOrFail($template) : new JobCardTemplate;
        $model->fill(['dealer_id' => $request->user()->dealer_id, 'title' => $data['title'], 'status' => $data['status'], 'lines' => json_encode($data['lines'] ?? []), 'faults' => json_encode($data['faults'] ?? [])])->save();

        return back()->with('status', 'Job card template saved.');
    }

    public function fromJob(Request $request, int $jobCard)
    {
        $this->manage();
        $job = JobCard::query()->forCurrentDealer()->with(['jobCardLines', 'jobCardFaults'])->findOrFail($jobCard);
        Gate::authorize('view', $job);
        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);
        JobCardTemplate::query()->create(['dealer_id' => $job->dealer_id, 'title' => $data['title'], 'status' => 'active',
            'lines' => $job->jobCardLines->map(fn ($line) => ['item_type' => $line->item_type, 'item_id' => $line->item_id, 'description' => $line->description, 'additional_description' => $line->additional_description, 'quantity' => $line->qty, 'unit_price_net' => $line->price, 'discount_rate' => $line->discount, 'vat_type_id' => $line->vat_type_id, 'vat_rate' => $line->vat])->toJson(), 'faults' => $job->jobCardFaults->pluck('description')->toJson()]);

        return redirect()->route('app.job-card-templates.index')->with('status', 'Template created from this job card.');
    }

    private function manage(): void
    {
        Gate::authorize('create', JobCard::class);
        abort_unless(request()->user()->hasOperationalPermission('service manager'), 403);
    }
}
