<?php

namespace App\Integrations;

use App\Models\ContactDeposit;
use App\Models\XeroSync;

final class XeroSyncData
{
    public static function forShow(XeroSync $sync): array
    {
        $contactId = $sync->entity_type === 'deposit'
            ? ContactDeposit::query()->forDealer($sync->dealer_id)->whereKey($sync->entity_id)->value('contact_id') : null;

        return ['id' => $sync->id, 'entity_type' => $sync->entity_type, 'entity_id' => $sync->entity_id, 'status' => $sync->status,
            'source_url' => $sync->entity_type === 'document' ? route('app.financial-documents.show', $sync->entity_id)
                : ($contactId ? route('app.contacts.show', $contactId) : null),
            'remote_id' => $sync->remote_id, 'remote_number' => $sync->remote_number, 'error' => $sync->error, 'remote_state' => $sync->remote_state,
            'checked_at' => $sync->checked_at?->toIso8601String(), 'retry_allowed' => in_array($sync->status, ['prepared', 'failed'], true)
                || ($sync->status === 'unknown' && $sync->first_sent_at?->gt(now()->subMinutes(5))),
            'attempts' => $sync->attempts->map(fn ($attempt) => ['user_id' => $attempt->user_id, 'status' => $attempt->status, 'message' => $attempt->message, 'created' => $attempt->created_at->toIso8601String()])->all()];
    }
}
