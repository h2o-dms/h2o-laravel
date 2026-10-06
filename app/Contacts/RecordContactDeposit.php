<?php

namespace App\Contacts;

use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Dealer;
use App\Models\User;
use App\Sales\Financials\DecimalMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordContactDeposit
{
    public function handle(Contact $contact, array $data, User $actor): ContactDeposit
    {
        return DB::transaction(function () use ($contact, $data, $actor): ContactDeposit {
            Gate::forUser($actor)->authorize('create', ContactDeposit::class);
            Dealer::query()->whereKey($actor->dealer_id)->lockForUpdate()->firstOrFail();
            $contact = Contact::query()->forDealer((int) $actor->dealer_id)->lockForUpdate()->findOrFail($contact->getKey());
            Gate::forUser($actor)->authorize('view', $contact);
            $attributes = [
                'contact_id' => (int) $contact->getKey(), 'amount' => DecimalMoney::decimal(DecimalMoney::cents((string) $data['amount'])),
                'note' => $data['note'] ?? '', 'cost_code' => $data['cost_code'],
                'bank_code' => $data['bank_code'] ?? '', 'bank_name' => $data['bank_name'] ?? '',
            ];
            if (isset($data['sale_id'])) {
                $attributes['sale_id'] = (int) $data['sale_id'];
            }
            if (! empty($data['received_at'])) {
                $attributes['created'] = CarbonImmutable::parse($data['received_at'], config('h2o.display_timezone'))->utc()->format('Y-m-d H:i:s');
            }
            $existing = ContactDeposit::query()->forDealer((int) $actor->dealer_id)
                ->where('request_uuid', $data['request_uuid'])->first();
            if ($existing) {
                foreach ($attributes as $key => $value) {
                    if ((string) $existing->{$key} !== (string) $value) {
                        throw ValidationException::withMessages(['request_uuid' => 'This receipt request was already used for different deposit details. Refresh and try again.']);
                    }
                }

                return $existing;
            }
            if (! in_array($contact->status, ['active', 'contact'], true)) {
                throw ValidationException::withMessages(['amount' => 'Deposits can only be recorded for an active contact.']);
            }

            return ContactDeposit::query()->create([...$attributes, 'dealer_id' => $actor->dealer_id,
                'user_id' => $actor->getKey(), 'user_name' => $actor->name, 'request_uuid' => $data['request_uuid'],
                'created' => $attributes['created'] ?? now('UTC'), 'status' => 'active', 'xero_status' => 'not_sent']);
        }, 3);
    }
}
