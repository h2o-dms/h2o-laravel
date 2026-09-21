<?php

namespace App\Http\Requests\Contacts;

use App\Contacts\ActiveContactEmail;
use App\CustomFields\DealerCustomFieldManager;
use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class ContactWriteRequest extends FormRequest
{
    private const GDPR_CHANNELS = ['post', 'sms', 'email', 'phone'];

    protected function prepareForValidation(): void
    {
        $this->merge([
            'kind' => mb_strtolower(trim((string) $this->input('kind'))),
            'type' => mb_strtolower(trim((string) $this->input('type'))),
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'company_name' => trim((string) $this->input('company_name')),
            'email' => ActiveContactEmail::normalize($this->input('email')),
            'alt_email' => ActiveContactEmail::normalize($this->input('alt_email')),
            'phone_number' => trim((string) $this->input('phone_number')),
            'mobile' => trim((string) $this->input('mobile')),
        ]);
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', 'in:person,company'],
            'type' => ['required', 'in:customer,supplier,both'],
            'first_name' => ['nullable', 'required_if:kind,person', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'company_name' => ['nullable', 'required_if:kind,company', 'string', 'max:100'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'alt_email' => ['nullable', 'email:rfc', 'max:255', 'different:email'],
            'phone_number' => ['nullable', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:100'],
            'address' => ['required', 'array'],
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.town' => ['nullable', 'string', 'max:255'],
            'address.county' => ['nullable', 'string', 'max:255'],
            'address.postcode' => ['nullable', 'string', 'max:50'],
            'address.country' => ['nullable', 'string', 'max:100'],
            'gdpr' => ['required', 'array'],
            'gdpr.post' => ['required', 'boolean'],
            'gdpr.sms' => ['required', 'boolean'],
            'gdpr.email' => ['required', 'boolean'],
            'gdpr.phone' => ['required', 'boolean'],
        ] + app(DealerCustomFieldManager::class)->rules((int) $this->user()->dealer_id, 'contacts');
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $dealerId = (int) $this->user()?->dealer_id;

            if (! $validator->errors()->has('email') && ActiveContactEmail::exists(
                (string) $this->input('email'),
                $dealerId,
                $this->contactId(),
            )) {
                $validator->errors()->add('email', ActiveContactEmail::MESSAGE);
            }

            if (! $validator->errors()->has('alt_email') && ActiveContactEmail::exists(
                (string) $this->input('alt_email'),
                $dealerId,
                $this->contactId(),
            )) {
                $validator->errors()->add('alt_email', ActiveContactEmail::MESSAGE);
            }
        });
    }

    public function contactAttributes(): array
    {
        $data = $this->validated();
        $address = $data['address'];
        $gdpr = $data['gdpr'];

        return [
            'kind' => $data['kind'],
            'type' => $data['type'],
            'first_name' => $data['first_name'] ?? '',
            'last_name' => $data['last_name'] ?? '',
            'name' => $data['kind'] === 'company' ? ($data['company_name'] ?? '') : null,
            'email' => $data['email'] ?? '',
            'alt_email' => $data['alt_email'] ?: null,
            'phone_number' => $data['phone_number'] ?? '',
            'mobile' => $data['mobile'] ?: null,
            'address' => [
                'address line 1' => $address['line_1'] ?? '',
                'address line 2' => $address['line_2'] ?? '',
                'town' => $address['town'] ?? '',
                'county' => $address['county'] ?? '',
                'postcode' => $address['postcode'] ?? '',
                'country' => $address['country'] ?? '',
            ],
            'gdpr' => collect(self::GDPR_CHANNELS)
                ->mapWithKeys(fn (string $channel): array => [
                    $channel => ($gdpr[$channel] ?? false) ? 'yes' : 'no',
                ])
                ->all(),
            'custom' => app(DealerCustomFieldManager::class)->mergeValues(
                (int) $this->user()->dealer_id,
                'contacts',
                $this->existingCustomValues(),
                $data['custom_fields'] ?? [],
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function existingCustomValues(): array
    {
        $id = $this->contactId();

        return $id
            ? (Contact::query()->forCurrentDealer()->find($id)?->custom ?? [])
            : [];
    }

    protected function contactId(): ?int
    {
        $contact = $this->route('contact');

        return is_numeric($contact) ? (int) $contact : null;
    }
}
