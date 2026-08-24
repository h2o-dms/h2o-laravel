<?php

namespace App\Http\Requests\Reminders;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReminderWriteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $this->user()->dealer_id)
                    ->where('status', 'active')),
            ],
            'linked_object_type' => ['nullable', Rule::in(['vehicle', 'sale', 'jobcard', 'contact', 'lead'])],
            'linked_object_id' => ['nullable', 'integer', 'required_with:linked_object_type'],
            'linked_object_label' => ['nullable', 'string', 'max:255'],
            'due_at' => ['nullable', 'date'],
            'email_notifications' => ['sometimes', 'boolean'],
        ];
    }
}
