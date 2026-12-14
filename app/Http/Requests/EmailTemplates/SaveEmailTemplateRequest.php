<?php

namespace App\Http\Requests\EmailTemplates;

use App\Models\EmailTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class SaveEmailTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', EmailTemplate::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'alias' => trim((string) $this->input('alias')),
            'subject' => trim((string) $this->input('subject')),
            'reply_address' => mb_strtolower(trim((string) $this->input('reply_address'))),
            'content' => trim((string) $this->input('content')),
        ]);
    }

    public function rules(): array
    {
        return [
            'channel' => ['sometimes', 'required', 'in:email,sms'],
            'name' => ['required', 'string', 'max:255'],
            'alias' => ['nullable', 'string', 'max:100'],
            'subject' => ['required', 'string', 'max:255'],
            'reply_address' => ['nullable', 'email:rfc', 'max:255'],
            'content' => ['required', 'string', $this->input('channel') === 'sms' ? 'max:459' : 'max:100000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('alias') === '') {
                return;
            }

            $id = (int) ($this->route('emailTemplate') ?: 0);
            $duplicate = EmailTemplate::query()
                ->where('dealer_id', $this->user()->dealer_id)
                ->where('status', 'active')
                ->when($id > 0, fn ($query) => $query->whereKeyNot($id))
                ->whereRaw('LOWER(alias) = ?', [mb_strtolower((string) $this->input('alias'))])
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('alias', 'This alias is already used by an active email template.');
            }
        }];
    }
}
