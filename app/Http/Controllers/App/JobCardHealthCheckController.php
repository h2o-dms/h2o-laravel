<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\JobCards\TechnicianJobCardAccess;
use App\JobCards\WorkshopHealthChecks;
use App\Models\JobCard;
use App\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class JobCardHealthCheckController extends Controller
{
    public function __construct(
        private readonly WorkshopHealthChecks $checks,
        private readonly TechnicianJobCardAccess $technicians,
    ) {}

    public function show(Request $request, int $jobCard): Response
    {
        $job = $this->job($request, $jobCard);
        $assigned = $this->checks->assigned($job)->first();
        $technician = $request->user()->operationalRole() === 'technician';
        abort_if($technician && ! $assigned, 404);
        $canManage = ! $technician && $this->canManage($request, $job);

        return Inertia::render('App/WorkshopHealthChecks/Show', [
            'number' => $job->number, 'registration' => $job->registration, 'back_url' => route(
                $technician ? 'app.technician.job-cards.show' : 'app.job-cards.show', $job,
            ),
            'check' => $assigned ? [
                'id' => $assigned->id, 'name' => $assigned->name, 'completed_at' => $assigned->completed_at,
                'revision' => hash('sha256', $assigned->items),
                'items' => collect($this->checks->items($assigned))->map(fn (array $item): array => [
                    'itemId' => (int) $item['itemId'], 'title' => $item['title'], 'section' => $item['section'] ?? '',
                    'severity' => $item['severity'] ?? '', 'note' => $item['note'] ?? '',
                    'media' => collect($item['media'] ?? [])->filter(fn ($media) => $this->validFilename($media['file'] ?? ''))
                        ->map(fn ($media) => ['filename' => $media['file'], 'url' => route('app.job-cards.health-check.download', [$job, $item['itemId'], $media['file']])])->values(),
                ])->values(),
            ] : null,
            'options' => $canManage && ! $assigned ? $this->checks->options($job->dealer_id)->get(['id', 'name']) : [],
            'action' => route('app.job-cards.health-check.show', $job),
            'settings_url' => $canManage ? route('app.health-checks.index') : null,
            'pdf_url' => $assigned?->completed_at ? route('app.job-cards.health-check.pdf', $job) : null,
            'quote_url' => $assigned?->completed_at && $job->contact_id && Gate::allows('create', Quote::class) && $this->checks->quoteItems($assigned)
                ? ($assigned->quote_id ? route('app.quotes.show', $assigned->quote_id) : route('app.quotes.create', ['health_check_job' => $job->id])) : null,
            'quote_created' => (bool) ($assigned->quote_id ?? 0),
            'can_edit' => ! $assigned?->completed_at && ($canManage || $technician),
            'can_remove' => $canManage && $assigned && ! $assigned->completed_at,
        ]);
    }

    public function assign(Request $request, int $jobCard): RedirectResponse
    {
        $job = $this->job($request, $jobCard);
        abort_unless($this->canManage($request, $job), 403);
        $data = $request->validate(['health_check_id' => ['required', 'integer', 'min:1']]);

        DB::transaction(function () use ($job, $data): void {
            $job = JobCard::query()->forCurrentDealer()->lockForUpdate()->findOrFail($job->id);
            abort_unless($this->canManage(request(), $job), 403);
            $this->checks->assign($job, (int) $data['health_check_id']);
        });

        return back()->with('status', 'Health check added to the job card.');
    }

    public function update(Request $request, int $jobCard): RedirectResponse
    {
        $job = $this->job($request, $jobCard);
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'revision' => ['required', 'string', 'size:64'],
            'complete' => ['required', 'boolean'],
            'items' => ['required', 'array', 'max:200'],
            'items.*.itemId' => ['required', 'integer', 'distinct'],
            'items.*.severity' => ['nullable', 'in:green,amber,red'],
            'items.*.note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $job, $data): void {
            $query = $this->checks->assigned($job);
            $assigned = $this->editable($request, $job, (int) $data['id']);
            if (! hash_equals(hash('sha256', $assigned->items), $data['revision'])) {
                throw ValidationException::withMessages(['items' => 'The health check changed. Reload it before saving.']);
            }
            $changes = collect($data['items'])->keyBy('itemId');
            $items = array_map(function (array $item) use ($changes): array {
                if ($change = $changes->get($item['itemId'])) {
                    $item['severity'] = $change['severity'] ?? '';
                    $item['note'] = $change['note'] ?? '';
                }

                return $item;
            }, $this->checks->items($assigned));
            $payload = ['items' => json_encode($items, JSON_THROW_ON_ERROR)];
            if ($data['complete']) {
                $payload['completed_at'] = now('UTC');
                if ($request->user()->operationalRole() === 'technician') {
                    $payload['technician_id'] = $request->user()->id;
                }
            }
            $query->update($payload);
        });

        return back()->with('status', $data['complete'] ? 'Health check completed.' : 'Health check saved.');
    }

    public function remove(Request $request, int $jobCard): RedirectResponse
    {
        $job = $this->job($request, $jobCard);
        abort_unless($this->canManage($request, $job), 403);
        $data = $request->validate(['id' => ['required', 'integer']]);
        $directory = DB::transaction(function () use ($request, $job, $data): string {
            $assigned = $this->editable($request, $job, (int) $data['id']);
            $this->checks->assigned($job)->where('id', $assigned->id)->delete();

            return $this->directory($job, $assigned);
        });
        Storage::disk('local')->deleteDirectory($directory);

        return back()->with('status', 'Health check draft removed.');
    }

    public function upload(Request $request, int $jobCard, int $item): RedirectResponse
    {
        $job = $this->job($request, $jobCard);
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov', 'max:20480'],
        ]);

        $path = null;
        try {
            DB::transaction(function () use ($request, $job, $item, $data, &$path): void {
                $assigned = $this->editable($request, $job, (int) $data['id']);
                $items = $this->checks->items($assigned);
                $line = array_search($item, array_map(fn ($entry) => (int) $entry['itemId'], $items), true);
                abort_if($line === false, 404);
                $media = $items[$line]['media'] ?? [];
                if (count($media) >= 10) {
                    throw ValidationException::withMessages(['file' => 'Up to 10 files can be attached per inspection item.']);
                }
                $file = $data['file'];
                $filename = Str::uuid().'.'.$file->extension();
                $path = $file->storeAs($this->directory($job, $assigned), $filename, 'local');
                abort_unless($path, 500, 'Unable to save the attachment.');
                $media[] = ['file' => $filename, 'type' => str_starts_with($file->getMimeType() ?? '', 'image/') ? 'image' : 'video'];
                $items[$line]['media'] = $media;
                $this->checks->assigned($job)->update(['items' => json_encode($items, JSON_THROW_ON_ERROR)]);
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return back()->with('status', 'Attachment uploaded.');
    }

    public function download(Request $request, int $jobCard, int $item, string $filename): StreamedResponse
    {
        $job = $this->job($request, $jobCard);
        $assigned = $this->checks->assigned($job)->first() ?? abort(404);
        $line = collect($this->checks->items($assigned))->first(fn ($entry) => (int) $entry['itemId'] === $item);
        abort_unless($this->validFilename($filename) && collect($line['media'] ?? [])->contains('file', $filename), 404);
        $path = $this->directory($job, $assigned).'/'.$filename;
        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->download($path);
        }
        $legacy = "sys_dealers/{$job->dealer_id}/jobs/{$job->id}/health/{$assigned->id}/{$filename}";
        abort_unless(Storage::disk('legacy_uploads')->exists($legacy), 404);

        return Storage::disk('legacy_uploads')->download($legacy);
    }

    public function removeAttachment(Request $request, int $jobCard, int $item, string $filename): RedirectResponse
    {
        $job = $this->job($request, $jobCard);
        $data = $request->validate(['id' => ['required', 'integer']]);
        abort_unless($this->validFilename($filename), 404);
        $path = DB::transaction(function () use ($request, $job, $item, $filename, $data): string {
            $assigned = $this->editable($request, $job, (int) $data['id']);
            $items = $this->checks->items($assigned);
            $line = array_search($item, array_map(fn ($entry) => (int) $entry['itemId'], $items), true);
            abort_if($line === false || ! collect($items[$line]['media'] ?? [])->contains('file', $filename), 404);
            $items[$line]['media'] = collect($items[$line]['media'])->reject(fn ($file) => $file['file'] === $filename)->values()->all();
            $this->checks->assigned($job)->update(['items' => json_encode($items, JSON_THROW_ON_ERROR)]);

            return $this->directory($job, $assigned).'/'.$filename;
        });
        Storage::disk('local')->delete($path);

        return back()->with('status', 'Attachment removed.');
    }

    public function pdf(Request $request, int $jobCard): HttpResponse
    {
        $job = $this->job($request, $jobCard);
        $assigned = $this->checks->assigned($job)->whereNotNull('completed_at')->first() ?? abort(404);

        return response($this->checks->pdf($job, $assigned), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="health-check-'.$job->id.'.pdf"',
        ]);
    }

    private function job(Request $request, int $id): JobCard
    {
        $user = $request->user();
        if ($user->operationalRole() === 'technician') {
            $job = $this->technicians->find($user, $id, true);
        } else {
            $job = JobCard::query()->forCurrentDealer()->findOrFail($id);
            Gate::authorize('view', $job);
        }
        abort_unless($job->dealer->health_check_enabled, 404);

        return $job;
    }

    private function canManage(Request $request, JobCard $job): bool
    {
        return ! $job->archived && in_array($job->status, ['active', 'awaiting approval'], true)
            && $request->user()->hasOperationalPermission(['service advisor', 'service manager']);
    }

    private function editable(Request $request, JobCard $job, int $id): object
    {
        $job = JobCard::query()->forCurrentDealer()->lockForUpdate()->findOrFail($job->id);
        $assigned = $this->checks->assigned($job)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
        if ($request->user()->operationalRole() === 'technician') {
            $this->technicians->find($request->user(), $job->id, true);
        } else {
            abort_unless($this->canManage($request, $job), 403);
        }
        if ($assigned->completed_at) {
            throw ValidationException::withMessages(['items' => 'This health check has already been completed.']);
        }

        return $assigned;
    }

    private function directory(JobCard $job, object $assigned): string
    {
        return "dealers/{$job->dealer_id}/job-cards/{$job->id}/health/{$assigned->id}";
    }

    private function validFilename(string $filename): bool
    {
        return preg_match('/\A[\w-]+\.[a-z0-9]+\z/i', $filename) === 1;
    }
}
