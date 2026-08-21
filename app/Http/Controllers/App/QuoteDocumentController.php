<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class QuoteDocumentController extends Controller
{
    public function store(Request $request, int $quote): RedirectResponse
    {
        $quote = $this->findQuote($quote);
        Gate::authorize('update', $quote);
        $data = $request->validate([
            'category' => ['required', 'string', 'in:attachment,second_page,image'],
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);
        $file = $data['file'];
        $category = $data['category'];

        if (in_array($category, ['second_page', 'image'], true)) {
            $quote->documents()
                ->where('category', $category)
                ->get()
                ->each(function (Document $document): void {
                    Storage::disk($document->storage_disk)->delete($document->storage_key);
                    $document->delete();
                });
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $storageKey = $file->storeAs(
            "dealers/{$quote->dealer_id}/quotes/{$quote->getKey()}",
            Str::uuid().'.'.$extension,
            'local',
        );

        $quote->documents()->create([
            'dealer_id' => $quote->dealer_id,
            'category' => $category,
            'name' => $file->getClientOriginalName(),
            'storage_disk' => 'local',
            'storage_key' => $storageKey,
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by_user_id' => $request->user()->getKey(),
        ]);

        return back()->with('status', 'Quote document uploaded.');
    }

    public function download(int $quote, int $document): StreamedResponse
    {
        $quote = $this->findQuote($quote);
        Gate::authorize('view', $quote);
        $document = $quote->documents()->findOrFail($document);

        abort_unless(Storage::disk($document->storage_disk)->exists($document->storage_key), 404);

        return Storage::disk($document->storage_disk)->download(
            $document->storage_key,
            $document->name,
        );
    }

    public function destroy(int $quote, int $document): RedirectResponse
    {
        $quote = $this->findQuote($quote);
        Gate::authorize('update', $quote);
        $document = $quote->documents()->findOrFail($document);
        Storage::disk($document->storage_disk)->delete($document->storage_key);
        $document->delete();

        return back()->with('status', 'Quote document removed.');
    }

    private function findQuote(int $quote): Quote
    {
        return Quote::query()->forCurrentDealer()->findOrFail($quote);
    }
}
