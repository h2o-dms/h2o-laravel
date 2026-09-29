<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class LeadDocumentController extends Controller
{
    public function store(Request $request, int $lead): RedirectResponse
    {
        $lead = $this->findLead($lead);
        Gate::authorize('update', $lead);

        $data = $request->validate([
            'documents' => ['required', 'array', 'min:1', 'max:10'],
            'documents.*' => ['required', 'file', 'max:25600'],
        ]);
        $storedPaths = [];

        try {
            foreach ($data['documents'] as $file) {
                $extension = preg_replace('/[^a-z0-9]+/', '', strtolower(
                    $file->getClientOriginalExtension() ?: $file->extension() ?: 'bin',
                )) ?: 'bin';
                $path = $file->storeAs(
                    "dealers/{$lead->dealer_id}/leads/{$lead->getKey()}",
                    Str::uuid().'.'.$extension,
                    'local',
                );
                abort_unless(is_string($path), 500, 'Unable to store the document.');
                $storedPaths[] = $path;

                $lead->leadDocuments()->create([
                    'dealer_id' => $lead->dealer_id,
                    'name' => $file->getClientOriginalName(),
                    'file' => $path,
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'created' => now('UTC'),
                    'created_by_id' => $request->user()->getKey(),
                ]);
            }
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);

            throw $exception;
        }

        return back()->with('status', count($storedPaths) === 1
            ? 'Lead document uploaded.'
            : count($storedPaths).' lead documents uploaded.');
    }

    public function download(int $lead, int $document): StreamedResponse
    {
        $lead = $this->findLead($lead);
        Gate::authorize('view', $lead);
        $document = $this->findDocument($lead, $document);
        [$disk, $path] = $this->storedLocation($lead, $document)
            ?? abort(404, 'Document file not found.');

        return Storage::disk($disk)->download($path, $this->downloadName($document));
    }

    public function destroy(int $lead, int $document): RedirectResponse
    {
        $lead = $this->findLead($lead);
        Gate::authorize('update', $lead);
        $document = $this->findDocument($lead, $document);
        $location = $this->storedLocation($lead, $document);

        if ($location && $location[0] === 'local') {
            Storage::disk('local')->delete($location[1]);
        }

        $document->delete();

        return back()->with('status', 'Lead document removed.');
    }

    private function findLead(int $id): Lead
    {
        return Lead::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->findOrFail($id);
    }

    private function findDocument(Lead $lead, int $id): LeadDocument
    {
        return $lead->leadDocuments()
            ->where('dealer_id', $lead->dealer_id)
            ->findOrFail($id);
    }

    /** @return array{string,string}|null */
    private function storedLocation(Lead $lead, LeadDocument $document): ?array
    {
        $file = ltrim(str_replace('\\', '/', (string) $document->file), '/');

        foreach (array_unique([
            $file,
            "dealers/{$lead->dealer_id}/leads/{$lead->getKey()}/".basename($file),
        ]) as $path) {
            if ($path !== '' && Storage::disk('local')->exists($path)) {
                return ['local', $path];
            }
        }

        $legacyPath = "sys_dealers/{$lead->dealer_id}/leads/{$lead->getKey()}/".basename($file);

        return Storage::disk('legacy_uploads')->exists($legacyPath)
            ? ['legacy_uploads', $legacyPath]
            : null;
    }

    private function downloadName(LeadDocument $document): string
    {
        $name = trim((string) $document->name) ?: basename((string) $document->file);
        $extension = pathinfo((string) $document->file, PATHINFO_EXTENSION);

        return $extension !== '' && pathinfo($name, PATHINFO_EXTENSION) === ''
            ? $name.'.'.$extension
            : $name;
    }
}
