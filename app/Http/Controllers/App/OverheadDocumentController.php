<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\OverheadTransaction;
use App\Models\OverheadTransactionDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class OverheadDocumentController extends Controller
{
    public function store(Request $request, int $overhead): RedirectResponse
    {
        $transaction = $this->findTransaction($overhead);
        Gate::authorize('manageDocuments', $transaction);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:25600', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx'],
        ]);
        $file = $data['file'];
        $extension = preg_replace('/[^a-z0-9]+/', '', strtolower(
            $file->getClientOriginalExtension() ?: $file->extension() ?: 'bin',
        )) ?: 'bin';
        $path = $file->storeAs(
            "dealers/{$transaction->dealer_id}/overheads/{$transaction->getKey()}",
            Str::uuid().'.'.$extension,
            'local',
        );
        abort_unless(is_string($path), 500, 'Unable to store the document.');

        try {
            $transaction->documents()->create([
                'dealer_id' => $transaction->dealer_id,
                'name' => trim((string) ($data['name'] ?? '')) ?: $file->getClientOriginalName(),
                'file' => basename($path),
                'storage_disk' => 'local',
                'storage_path' => $path,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'created' => now('UTC'),
                'created_by_id' => $request->user()->getKey(),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        return back()->with('status', 'Overhead document uploaded successfully.');
    }

    public function download(int $overhead, int $document): StreamedResponse
    {
        $transaction = $this->findTransaction($overhead);
        Gate::authorize('view', $transaction);
        $document = $this->findDocument($transaction, $document);
        [$disk, $path] = $this->storedLocation($transaction, $document)
            ?? abort(404, 'Document file not found.');

        return Storage::disk($disk)->download($path, $this->downloadName($document));
    }

    public function destroy(int $overhead, int $document): RedirectResponse
    {
        $transaction = $this->findTransaction($overhead);
        Gate::authorize('manageDocuments', $transaction);
        $document = $this->findDocument($transaction, $document);
        $location = $this->storedLocation($transaction, $document);

        if ($location && $location[0] === 'local') {
            Storage::disk('local')->delete($location[1]);
        }

        $document->delete();

        return back()->with('status', 'Overhead document removed successfully.');
    }

    private function findTransaction(int $overhead): OverheadTransaction
    {
        return OverheadTransaction::query()->forCurrentDealer()->findOrFail($overhead);
    }

    private function findDocument(OverheadTransaction $transaction, int $document): OverheadTransactionDocument
    {
        return $transaction->documents()->where('dealer_id', $transaction->dealer_id)->findOrFail($document);
    }

    /** @return array{string,string}|null */
    private function storedLocation(
        OverheadTransaction $transaction,
        OverheadTransactionDocument $document,
    ): ?array {
        if ($document->storage_disk && $document->storage_path
            && Storage::disk($document->storage_disk)->exists($document->storage_path)) {
            return [$document->storage_disk, $document->storage_path];
        }

        $filename = basename((string) $document->file);
        $legacyPath = "sys_dealers/{$transaction->dealer_id}/overheads-transactions/{$transaction->getKey()}/{$filename}";

        return $filename !== '' && Storage::disk('legacy_uploads')->exists($legacyPath)
            ? ['legacy_uploads', $legacyPath]
            : null;
    }

    private function downloadName(OverheadTransactionDocument $document): string
    {
        $name = trim((string) $document->name) ?: basename((string) $document->file);
        $extension = pathinfo((string) $document->file, PATHINFO_EXTENSION);

        return $extension !== '' && pathinfo($name, PATHINFO_EXTENSION) === ''
            ? $name.'.'.$extension
            : $name;
    }
}
