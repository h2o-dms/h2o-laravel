<?php

namespace App\Contacts;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class MergeContacts
{
    public function handle(int $sourceId, int $targetId, User $actor): Contact
    {
        return DB::transaction(function () use ($sourceId, $targetId, $actor): Contact {
            Dealer::query()->whereKey($actor->dealer_id)->lockForUpdate()->firstOrFail();
            $contacts = Contact::query()->forDealer($actor->dealer_id)->whereIn('id', [$sourceId, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $contacts->get($sourceId);
            $target = $contacts->get($targetId);
            abort_unless($source && $target, 404);
            Gate::authorize('merge', $source);
            if ($sourceId === $targetId || $target->status !== 'active' || $source->merged_into_contact_id) {
                throw ValidationException::withMessages(['target_id' => 'Choose a different active contact.']);
            }
            $sourceXeroId = $source->xero_id;
            $targetXeroId = $target->xero_id;
            foreach (['email', 'alt_email', 'phone_number', 'mobile', 'first_name', 'last_name', 'xero_id'] as $field) {
                if (! $target->$field && $source->$field) {
                    $target->$field = $source->$field;
                }
            }
            foreach (['address', 'custom'] as $field) {
                $target->$field = array_replace($source->$field ?? [], array_filter($target->$field ?? [], fn ($value) => $value !== null && $value !== ''));
            }
            foreach (['last_customer_email_at', 'last_mailshot_on'] as $field) {
                if ($source->$field && (! $target->$field || $source->$field->gt($target->$field))) {
                    $target->$field = $source->$field;
                }
            }
            $target->save();
            foreach (['sales', 'jobCards', 'links', 'partPurchases', 'partSales', 'leads', 'suppliedVehicles', 'contactDeposits', 'financialDocuments', 'overheadTransactions', 'vehicleSupplierCreditNotes'] as $relation) {
                $relationQuery = $source->$relation();
                $relationQuery->where('dealer_id', $actor->dealer_id)->update([$relationQuery->getForeignKeyName() => $targetId]);
            }
            DB::table('vehicle_extras')->where('trade_in_contact_id', $sourceId)->whereIn('id', DB::table('vehicles')->select('id')->where('dealer_id', $actor->dealer_id))->update(['trade_in_contact_id' => $targetId]);
            DB::table('parts')->where('dealer_id', $actor->dealer_id)->where('last_supplier_id', $sourceId)->update(['last_supplier_id' => $targetId]);
            $source->notes()->where('dealer_id', $actor->dealer_id)->update(['notable_id' => $targetId]);
            $source->reminders()->where('dealer_id', $actor->dealer_id)->update(['linked_object_id' => $targetId]);
            DB::table('emails')->where('dealer_id', $actor->dealer_id)->where('person_type', 'contact')->where('person', $sourceId)->update(['person' => $targetId]);
            DB::table('conversation_messages')->where('type', 'tag')
                ->whereIn('conversation_id', DB::table('conversations')->select('id')->where('dealer_id', $actor->dealer_id))
                ->orderBy('id')->chunkById(100, function ($messages) use ($sourceId, $target): void {
                    foreach ($messages as $message) {
                        $tag = json_decode($message->content, true);
                        if (! is_array($tag) || ($tag['type'] ?? null) !== 'contact' || (int) ($tag['id'] ?? 0) !== $sourceId) {
                            continue;
                        }
                        $tag = array_replace($tag, ['id' => $target->id, 'name' => ContactData::forIndex($target)['display_name'],
                            'mobile' => $target->mobile ?: $target->phone_number]);
                        DB::table('conversation_messages')->where('id', $message->id)->update(['content' => json_encode($tag, JSON_THROW_ON_ERROR)]);
                    }
                });
            $source->update(['status' => 'archived', 'merged_into_contact_id' => $targetId, 'xero_id' => null]);
            $target->notes()->create([
                'dealer_id' => $actor->dealer_id,
                'content' => 'Merged contact #'.$sourceId.' ('.ContactData::forIndex($source)['display_name'].') into this contact.'
                    .' Xero IDs before merge: source '.($sourceXeroId ?: 'none').'; selected contact '.($targetXeroId ?: 'none')
                    .'. Retained Xero ID: '.($target->xero_id ?: 'none').'.',
                'author_user_id' => $actor->id, 'author_name' => $actor->name, 'type' => 'general', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $target;
        });
    }
}
