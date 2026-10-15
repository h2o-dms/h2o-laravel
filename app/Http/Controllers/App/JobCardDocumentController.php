<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\JobCards\JobCardActivityLogger;
use App\JobCards\TechnicianJobCardAccess;
use App\Models\JobCard;
use App\Models\JobCardDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class JobCardDocumentController extends Controller
{
    public function store(
        Request $request,
        int $jobCard,
        TechnicianJobCardAccess $access,
        JobCardActivityLogger $activity,
    ): RedirectResponse {
        $jobCard = $this->findJobCard($request, $access, $jobCard, true);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:40960'],
        ], ['file.max' => 'The document is too large. Choose a file up to 40 MB.']);
        $file = $data['file'];
        $extension = preg_replace('/[^a-z0-9]+/', '', strtolower(
            $file->getClientOriginalExtension() ?: $file->extension() ?: 'bin',
        )) ?: 'bin';
        $path = $file->storeAs(
            "dealers/{$jobCard->dealer_id}/job-cards/{$jobCard->getKey()}",
            Str::uuid().'.'.$extension,
            'local',
        );
        abort_unless(is_string($path), 500, 'Unable to store the document.');

        try {
            $document = $jobCard->jobCardDocuments()->create([
                'dealer_id' => $jobCard->dealer_id,
                'name' => trim($data['name']),
                'file' => $path,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'created' => now('UTC'),
                'created_by_id' => $request->user()->getKey(),
            ]);
            $activity->record(
                $jobCard,
                $request->user(),
                'document_uploaded',
                'documents',
                'Document uploaded',
                [['field' => 'Document', 'before' => null, 'after' => $document->name]],
                ['document_id' => $document->getKey(), 'mime' => $document->mime, 'size' => $document->size],
            );
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Job card document uploaded.');
    }

    public function download(
        Request $request,
        int $jobCard,
        int $document,
        TechnicianJobCardAccess $access,
    ): StreamedResponse {
        $jobCard = $this->findJobCard($request, $access, $jobCard);
        $document = $this->findDocument($jobCard, $document);
        [$disk, $path] = $this->storedLocation($jobCard, $document)
            ?? abort(404, 'Document file not found.');

        return Storage::disk($disk)->download($path, $this->downloadName($document));
    }

    public function destroy(
        Request $request,
        int $jobCard,
        int $document,
        TechnicianJobCardAccess $access,
        JobCardActivityLogger $activity,
    ): RedirectResponse {
        $jobCard = $this->findJobCard($request, $access, $jobCard, true);
        $document = $this->findDocument($jobCard, $document);
        $location = $this->storedLocation($jobCard, $document);

        if ($location && $location[0] === 'local') {
            Storage::disk('local')->delete($location[1]);
        }

        $name = $document->name;
        $documentId = $document->getKey();
        $document->delete();
        $activity->record(
            $jobCard,
            $request->user(),
            'document_removed',
            'documents',
            'Document removed',
            [['field' => 'Document', 'before' => $name, 'after' => null]],
            ['document_id' => $documentId],
        );

        return back()->with('status', 'Job card document removed.');
    }

    private function findJobCard(
        Request $request,
        TechnicianJobCardAccess $access,
        int $id,
        bool $write = false,
    ): JobCard {
        $user = $request->user();

        if ($user?->operationalRole() === 'technician') {
            return $access->find($user, $id);
        }

        $jobCard = JobCard::query()->forCurrentDealer()->findOrFail($id);
        Gate::authorize($write ? 'update' : 'view', $jobCard);

        return $jobCard;
    }

    private function findDocument(JobCard $jobCard, int $id): JobCardDocument
    {
        return $jobCard->jobCardDocuments()
            ->where('dealer_id', $jobCard->dealer_id)
            ->findOrFail($id);
    }

    /** @return array{string,string}|null */
    private function storedLocation(JobCard $jobCard, JobCardDocument $document): ?array
    {
        $file = ltrim(str_replace('\\', '/', (string) $document->file), '/');

        foreach (array_unique([
            $file,
            "dealers/{$jobCard->dealer_id}/job-cards/{$jobCard->getKey()}/".basename($file),
        ]) as $path) {
            if ($path !== '' && Storage::disk('local')->exists($path)) {
                return ['local', $path];
            }
        }

        $legacyPath = "sys_dealers/{$jobCard->dealer_id}/jobs/{$jobCard->getKey()}/".basename($file);

        return Storage::disk('legacy_uploads')->exists($legacyPath)
            ? ['legacy_uploads', $legacyPath]
            : null;
    }

    private function downloadName(JobCardDocument $document): string
    {
        $name = trim((string) $document->name) ?: basename((string) $document->file);
        $extension = pathinfo((string) $document->file, PATHINFO_EXTENSION);

        return $extension !== '' && pathinfo($name, PATHINFO_EXTENSION) === ''
            ? $name.'.'.$extension
            : $name;
    }
}
