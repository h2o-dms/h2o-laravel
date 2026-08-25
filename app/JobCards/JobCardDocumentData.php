<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\JobCardDocument;

final class JobCardDocumentData
{
    /** @return array<int, array<string, mixed>> */
    public static function collection(JobCard $jobCard): array
    {
        return $jobCard->jobCardDocuments
            ->sortByDesc('created')
            ->map(fn (JobCardDocument $document): array => [
                'id' => (int) $document->getKey(),
                'name' => $document->name,
                'mime' => $document->mime,
                'size' => $document->size ? (int) $document->size : null,
                'created_at' => $document->created?->toIso8601String(),
                'created_by' => $document->createdBy?->name,
                'download_url' => route('app.job-cards.documents.download', [$jobCard, $document]),
                'delete_url' => route('app.job-cards.documents.destroy', [$jobCard, $document]),
            ])
            ->values()
            ->all();
    }
}
