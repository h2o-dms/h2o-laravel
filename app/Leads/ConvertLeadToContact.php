<?php

namespace App\Leads;

use App\Contacts\ActiveContactEmail;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadPipeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConvertLeadToContact
{
    public function handle(Lead $lead): Contact
    {
        return DB::transaction(function () use ($lead): Contact {
            $lead = Lead::query()->lockForUpdate()->findOrFail($lead->getKey());

            if ($lead->status !== LeadStatus::Active->value) {
                throw ValidationException::withMessages([
                    'status' => 'Only an active lead can be converted.',
                ]);
            }

            $contact = $this->resolveContact($lead);

            if ($contact->type === 'supplier') {
                $contact->update(['type' => 'both']);
            }

            $lead->update([
                'customer_id' => $contact->getKey(),
                'first_name' => $contact->first_name,
                'last_name' => $contact->last_name,
                'email' => $contact->email,
                'mobile_number' => $contact->mobile ?? '',
                'phone_number' => $contact->phone_number,
                'address' => $contact->address ?? [],
                'status' => LeadStatus::Closed->value,
                'pipeline_id' => LeadPipeline::query()->forBoard($lead->dealer_id, 'closed')
                    ->whereRaw('LOWER(name) = ?', ['converted'])->value('id') ?? LeadPipeline::defaultFor($lead->dealer_id, 'closed'),
                'pipeline_order' => 0,
                'closed_at' => now(),
                'converted_at' => now(),
                'updated_at' => now(),
            ]);

            return $contact;
        });
    }

    private function resolveContact(Lead $lead): Contact
    {
        if ($lead->customer_id) {
            $contact = Contact::query()
                ->forDealer((int) $lead->dealer_id)
                ->where('status', 'active')
                ->find($lead->customer_id);

            if ($contact) {
                return $contact;
            }
        }

        $email = ActiveContactEmail::normalize($lead->email);

        if ($email !== '') {
            $matches = Contact::query()
                ->forDealer((int) $lead->dealer_id)
                ->where('status', 'active')
                ->where(function ($query) use ($email): void {
                    $query->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                        ->orWhereRaw('LOWER(TRIM(alt_email)) = ?', [$email]);
                })
                ->limit(2)
                ->get();

            if ($matches->count() === 1) {
                return $matches->first();
            }

            if ($matches->count() > 1) {
                throw ValidationException::withMessages([
                    'contact_id' => 'More than one active contact uses this email. Select the correct contact before converting.',
                ]);
            }
        }

        return Contact::query()->create([
            'kind' => 'person',
            'type' => 'customer',
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name ?? '',
            'name' => null,
            'email' => $email,
            'phone_number' => $lead->phone_number ?? '',
            'mobile' => $lead->mobile_number ?: null,
            'status' => 'active',
            'dealer_id' => $lead->dealer_id,
            'address' => $lead->address ?? [],
            'gdpr' => [
                'post' => 'no',
                'sms' => 'no',
                'email' => 'no',
                'phone' => 'no',
            ],
            'comms' => [],
            'custom' => [],
            'created_date' => now(),
        ]);
    }
}
