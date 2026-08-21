<?php

namespace App\Http\Requests\Leads;

use App\Contacts\ActiveContactEmail;
use App\CustomFields\DealerCustomFieldManager;
use App\Leads\LeadSource;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class LeadWriteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'contact_id' => $this->integer('contact_id') ?: null,
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'email' => ActiveContactEmail::normalize($this->input('email')),
            'mobile_number' => trim((string) $this->input('mobile_number')),
            'phone_number' => trim((string) $this->input('phone_number')),
            'salesperson_id' => $this->integer('salesperson_id') ?: null,
            'source' => mb_strtolower(trim((string) $this->input('source'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'contact_id' => ['nullable', 'integer', 'min:1'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email:rfc', 'max:100'],
            'mobile_number' => ['required', 'string', 'max:35'],
            'phone_number' => ['nullable', 'string', 'max:35'],
            'salesperson_id' => ['nullable', 'integer', 'min:1'],
            'source' => ['required', Rule::enum(LeadSource::class)],
            'address' => ['required', 'array'],
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.town' => ['nullable', 'string', 'max:255'],
            'address.county' => ['nullable', 'string', 'max:255'],
            'address.postcode' => ['nullable', 'string', 'max:50'],
            'address.country' => ['nullable', 'string', 'max:100'],
        ] + app(DealerCustomFieldManager::class)->rules((int) $this->user()->dealer_id, 'lead manager');
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $dealerId = (int) $this->user()?->dealer_id;

            if ($this->integer('contact_id') > 0 && ! Contact::query()
                ->forDealer($dealerId)
                ->whereKey($this->integer('contact_id'))
                ->where('status', 'active')
                ->exists()) {
                $validator->errors()->add('contact_id', 'The selected contact is not available for this dealer.');
            }

            if ($this->integer('salesperson_id') > 0 && ! User::query()
                ->whereKey($this->integer('salesperson_id'))
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->whereIn('type', ['sales executive', 'sales manager'])
                ->exists()) {
                $validator->errors()->add('salesperson_id', 'The selected salesperson is not available for this dealer.');
            }
        });
    }

    /** @return array<string, mixed> */
    public function leadAttributes(): array
    {
        $data = $this->validated();
        $contact = ! empty($data['contact_id'])
            ? Contact::query()
                ->forDealer((int) $this->user()->dealer_id)
                ->where('status', 'active')
                ->findOrFail($data['contact_id'])
            : null;
        $address = $contact?->address ?? [
            'address line 1' => $data['address']['line_1'] ?? '',
            'address line 2' => $data['address']['line_2'] ?? '',
            'town' => $data['address']['town'] ?? '',
            'county' => $data['address']['county'] ?? '',
            'postcode' => $data['address']['postcode'] ?? '',
            'country' => $data['address']['country'] ?? '',
        ];

        return [
            'customer_id' => $contact?->getKey(),
            'first_name' => $contact?->first_name ?? $data['first_name'],
            'last_name' => $contact?->last_name ?? ($data['last_name'] ?? ''),
            'email' => $contact?->email ?? ($data['email'] ?? ''),
            'mobile_number' => $contact?->mobile ?? $data['mobile_number'],
            'phone_number' => $contact?->phone_number ?? ($data['phone_number'] ?? ''),
            'salesperson_id' => $data['salesperson_id'] ?? null,
            'source' => $data['source'],
            'address' => $address,
            'updated_at' => now(),
            'custom' => app(DealerCustomFieldManager::class)->mergeValues(
                (int) $this->user()->dealer_id,
                'lead manager',
                $this->existingCustomValues(),
                $data['custom_fields'] ?? [],
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function existingCustomValues(): array
    {
        $lead = $this->route('lead');

        return is_numeric($lead)
            ? (Lead::query()->forCurrentDealer()->find((int) $lead)?->custom ?? [])
            : [];
    }
}
