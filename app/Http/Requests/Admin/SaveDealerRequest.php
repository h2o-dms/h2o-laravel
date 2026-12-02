<?php

namespace App\Http\Requests\Admin;

use App\Models\Dealer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveDealerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->hasAdminPermission('dealers.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'contact_number' => trim((string) $this->input('contact_number')),
            'reply_to_name' => trim((string) $this->input('reply_to_name')),
            'reply_to_email' => mb_strtolower(trim((string) $this->input('reply_to_email'))),
            'subscription_notes' => trim((string) $this->input('subscription_notes')),
        ]);
    }

    public function rules(): array
    {
        $dealer = $this->route('dealer');
        $dealerId = $dealer instanceof Dealer ? $dealer->getKey() : $dealer;
        $hasPlan = filled($this->input('plan_id'));

        return [
            'name' => ['required', 'string', 'max:255'],
            'first_name' => [$this->isMethod('post') ? 'required' : 'exclude', 'string', 'max:100'],
            'last_name' => [$this->isMethod('post') ? 'required' : 'exclude', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('dealers', 'email')->ignore($dealerId),
                ...($this->isMethod('post') ? [Rule::unique('users', 'email')] : [])],
            'contact_number' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(['active', 'inactive', 'archived'])],
            'currency' => ['required', Rule::in(['EUR', 'GBP', 'USD'])],
            'monthly_value' => ['sometimes', 'required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'simi' => ['sometimes', 'required', 'boolean'],
            'sales_sheet' => ['sometimes', 'required', Rule::in([0, 1])],
            'closed_pipeline_enabled' => ['sometimes', 'required', 'boolean'],
            'health_check_enabled' => ['sometimes', 'required', 'boolean'],
            'reply_to_name' => ['nullable', 'string', 'max:255'],
            'reply_to_email' => ['nullable', 'email:rfc', 'max:255'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'subscription_status' => [Rule::requiredIf($hasPlan), 'nullable', Rule::in(['trialing', 'active', 'past_due', 'paused', 'cancelled'])],
            'trial_end' => ['nullable', 'date'],
            'period_start' => [Rule::requiredIf($hasPlan), 'nullable', 'date'],
            'period_end' => [Rule::requiredIf($hasPlan), 'nullable', 'date', 'after_or_equal:period_start'],
            'subscription_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
