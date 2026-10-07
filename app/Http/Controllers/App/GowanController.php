<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Integrations\Gowan\GowanDelivery;
use App\Jobs\GenerateGowanExport;
use App\Models\GowanExport;
use App\Models\GowanSetting;
use App\Models\Integration;
use App\Tenancy\DealerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class GowanController extends Controller
{
    public function index(DealerContext $context)
    {
        Gate::authorize('viewAny', Integration::class);

        return Inertia::render('App/Integrations/Gowan', [
            'settings' => GowanSetting::query()->where('dealer_id', $context->id())->first(),
            'sftp_configured' => GowanDelivery::configured(),
            'exports' => GowanExport::query()->where('dealer_id', $context->id())->latest()->paginate(20),
        ]);
    }

    public function update(Request $request, DealerContext $context)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate([
            'dealer_code' => ['required', 'regex:/^[A-Za-z0-9_-]{1,40}$/', Rule::unique('gowan_settings')->ignore(GowanSetting::query()->where('dealer_id', $context->id())->value('id'))],
            'dealer_name' => 'required|string|max:150', 'enabled' => 'required|boolean', 'scheduled' => 'required|boolean',
            'sftp_enabled' => 'required|boolean', 'part_franchises' => 'nullable|array|max:5000', 'part_franchises.*' => 'required|string|max:100',
        ]);
        GowanSetting::query()->updateOrCreate(['dealer_id' => $context->id()], $data);

        return back()->with('status', 'Gowan settings saved.');
    }

    public function store(Request $request, DealerContext $context)
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate(['dataset' => ['required', Rule::in(GowanExport::DATASETS)],
            'from_date' => 'required|date_format:Y-m-d', 'to_date' => 'required|date_format:Y-m-d|after_or_equal:from_date|before_or_equal:today', 'request_uuid' => 'required|uuid']);
        $settings = GowanSetting::query()->where('dealer_id', $context->id())->where('enabled', true)->first();
        if (! $settings) {
            throw ValidationException::withMessages(['export' => 'Save and enable Gowan settings first.']);
        }
        $export = GowanExport::query()->firstOrCreate(['request_uuid' => $data['request_uuid']], $data + [
            'dealer_id' => $context->id(), 'settings_snapshot' => $settings->snapshot(),
        ]);
        abort_unless((int) $export->dealer_id === $context->id(), 404);
        if ($export->dataset !== $data['dataset'] || $export->from_date->toDateString() !== $data['from_date'] || $export->to_date->toDateString() !== $data['to_date']) {
            throw ValidationException::withMessages(['export' => 'This request belongs to another export. Refresh before generating a new file.']);
        }
        if ($export->wasRecentlyCreated || $export->status === 'failed') {
            GenerateGowanExport::dispatch($export->id);
        }

        return back()->with('status', 'Gowan export queued. Refresh the history to check progress.');
    }

    public function download(DealerContext $context, int $export)
    {
        Gate::authorize('viewAny', Integration::class);
        $model = GowanExport::query()->where('dealer_id', $context->id())->where('status', 'ready')->findOrFail($export);
        abort_unless(Storage::disk('local')->exists($model->path), 404);

        return Storage::disk('local')->download($model->path, $model->dataset.'_'.$model->from_date->format('Ymd').'_'.$model->to_date->format('Ymd').'.csv', ['Cache-Control' => 'private, no-store']);
    }

    public function send(DealerContext $context, int $export, GowanDelivery $delivery)
    {
        Gate::authorize('updateAny', Integration::class);
        $model = GowanExport::query()->where('dealer_id', $context->id())->findOrFail($export);
        $delivery->send($model);

        return back()->with($model->delivery_status === 'sent' ? 'status' : 'error', $model->delivery_status === 'sent' ? 'Gowan file delivered.' : 'SFTP delivery failed. See the export history.');
    }
}
