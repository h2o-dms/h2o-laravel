<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminAuditLogger;
use App\Admin\Imports\H2oV3Package;
use App\Http\Controllers\Controller;
use App\Jobs\ImportH2oV3Dealer;
use App\Models\Dealer;
use App\Models\DealerImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class DealerImportController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize($request);

        return Inertia::render('Admin/DealerImports/Index', [
            'dealers' => Dealer::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'imports' => DealerImport::query()->orderByDesc('id')->limit(100)->get()->map(fn ($import) => $this->data($import)),
            'selected_dealer_id' => (int) $request->query('dealer', 0),
        ]);
    }

    public function store(Request $request, H2oV3Package $package, AdminAuditLogger $audit): RedirectResponse
    {
        $this->authorize($request);
        $data = $request->validate([
            'dealer_id' => ['required', 'integer', Rule::exists('dealers', 'id')->where('status', 'active')],
            'package' => ['required', 'file', 'extensions:zip', 'max:51200'],
        ]);
        $upload = $request->file('package');
        $decoded = $package->read($upload->getRealPath());
        $fingerprint = hash_file('sha256', $upload->getRealPath());
        $previous = DealerImport::query()->where('dealer_id', $data['dealer_id'])->where('fingerprint', $fingerprint)->first();
        if ($previous) {
            return redirect()->route('admin.dealer-imports.show', $previous)->with('status', 'This package was already uploaded for this dealer. Review its existing import.');
        }
        $package->validateDestination(Dealer::findOrFail($data['dealer_id']), $decoded['modules']);
        $path = $upload->store('dealer-imports/'.$data['dealer_id'], 'local');
        try {
            $import = DealerImport::query()->create([
                'dealer_id' => $data['dealer_id'], 'created_by_user_id' => $request->user('admin')->id,
                'filename' => basename($upload->getClientOriginalName()), 'package_path' => $path,
                'fingerprint' => $fingerprint, 'preview' => $decoded['preview'], 'status' => 'preview',
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        $audit->record($request, 'dealer-import.previewed', $import, Dealer::findOrFail($import->dealer_id), ['counts' => $decoded['preview']['counts']]);

        return redirect()->route('admin.dealer-imports.show', $import);
    }

    public function show(Request $request, DealerImport $import): Response
    {
        $this->authorize($request);

        return Inertia::render('Admin/DealerImports/Show', ['import' => $this->data($import)]);
    }

    public function execute(Request $request, DealerImport $import, AdminAuditLogger $audit): RedirectResponse
    {
        $this->authorize($request);
        $request->validate(['confirmed' => ['accepted']]);
        DB::transaction(function () use ($import): void {
            $locked = DealerImport::query()->lockForUpdate()->findOrFail($import->id);
            if (! in_array($locked->status, ['preview', 'failed'], true)) {
                throw ValidationException::withMessages(['confirmed' => 'This import has already been started or cancelled.']);
            }
            abort_unless(Dealer::query()->whereKey($locked->dealer_id)->where('status', 'active')->exists(), 422, 'The selected dealer is no longer active.');
            $locked->update(['status' => 'queued', 'error' => null]);
            ImportH2oV3Dealer::dispatch($locked->id)->afterCommit();
        });
        $audit->record($request, 'dealer-import.started', $import, Dealer::findOrFail($import->dealer_id));

        return back()->with('status', 'Import queued. Its history will show the result.');
    }

    public function cancel(Request $request, DealerImport $import, AdminAuditLogger $audit): RedirectResponse
    {
        $this->authorize($request);
        DB::transaction(function () use ($import): void {
            $locked = DealerImport::query()->lockForUpdate()->findOrFail($import->id);
            abort_unless(in_array($locked->status, ['preview', 'failed'], true), 422);
            $locked->update(['status' => 'cancelled']);
            Storage::disk('local')->delete($locked->package_path);
        });
        $audit->record($request, 'dealer-import.cancelled', $import, Dealer::findOrFail($import->dealer_id));

        return back()->with('status', 'Import cancelled and uploaded package removed.');
    }

    private function data(DealerImport $import): array
    {
        return [
            'id' => $import->id, 'dealer_id' => $import->dealer_id, 'dealer_name' => Dealer::query()->whereKey($import->dealer_id)->value('name'),
            'filename' => $import->filename, 'status' => $import->status, 'preview' => $import->preview, 'result' => $import->result ? ['counts' => $import->result['counts']] : null,
            'error' => $import->error, 'created_at' => $import->created_at->toIso8601String(), 'completed_at' => $import->completed_at?->toIso8601String(),
        ];
    }

    private function authorize(Request $request): void
    {
        abort_unless($request->user('admin')?->hasAdminPermission('dealer-imports.manage'), 403);
    }
}
