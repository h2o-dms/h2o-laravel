<?php

namespace App\Quotes;

use App\Models\Dealer;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CopyQuote
{
    public function handle(Quote $source, User $actor): Quote
    {
        $copiedFiles = [];
        try {
            return DB::transaction(function () use ($source, $actor, &$copiedFiles): Quote {
                Dealer::query()->whereKey($actor->dealer_id)->lockForUpdate()->firstOrFail();
                $source = Quote::query()->forDealer((int) $actor->dealer_id)->with(['quoteLines', 'documents'])
                    ->lockForUpdate()->findOrFail($source->getKey());
                Gate::forUser($actor)->authorize('view', $source);
                Gate::forUser($actor)->authorize('create', Quote::class);
                $copy = $source->replicate(['converted_type', 'converted_id', 'printed_at', 'sent_at']);
                $copy->version = (int) Quote::query()->forDealer((int) $actor->dealer_id)
                    ->where('number', $source->number)->max('version') + 1;
                $copy->xero_id = 'QUOTE-'.str_pad((string) $source->number, 4, '0', STR_PAD_LEFT).'-V'.$copy->version;
                $copy->status = 'draft';
                $copy->added_by = $actor->name;
                $copy->created_by_user_id = $actor->getKey();
                $copy->updated_by_user_id = $actor->getKey();
                $copy->date = now('UTC');
                $copy->document_date = now(config('h2o.display_timezone'))->toDateString();
                $copy->update_date = now('UTC');
                $copy->save();
                foreach ($source->quoteLines as $line) {
                    $copiedLine = $line->replicate();
                    $copiedLine->quote_id = $copy->getKey();
                    $copiedLine->save();
                }
                foreach ($source->documents as $document) {
                    $disk = Storage::disk($document->storage_disk);
                    $key = "dealers/{$actor->dealer_id}/quotes/{$copy->getKey()}/".Str::uuid().'.'.pathinfo($document->storage_key, PATHINFO_EXTENSION);
                    if (! $disk->exists($document->storage_key) || ! $disk->copy($document->storage_key, $key)) {
                        throw ValidationException::withMessages(['quote' => 'A quote attachment could not be copied. Restore the original file and try again.']);
                    }
                    $copiedFiles[] = [$document->storage_disk, $key];
                    $copy->documents()->create([...$document->only(['dealer_id', 'category', 'name', 'storage_disk', 'mime', 'size']),
                        'storage_key' => $key, 'uploaded_by_user_id' => $actor->getKey()]);
                }

                return $copy;
            });
        } catch (Throwable $exception) {
            foreach ($copiedFiles as [$disk, $key]) {
                Storage::disk($disk)->delete($key);
            }
            throw $exception;
        }
    }
}
