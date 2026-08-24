<?php

namespace App\Http\Requests\Conversations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConversationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['direct', 'group'])],
            'title' => ['nullable', 'string', 'max:255', Rule::requiredIf($this->input('type') === 'group')],
            'participant_ids' => ['required', 'array', $this->input('type') === 'direct' ? 'size:1' : 'min:1'],
            'participant_ids.*' => [
                'integer',
                'distinct',
                Rule::notIn([$this->user()->getKey()]),
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $this->user()->dealer_id)
                    ->where('status', 'active')),
            ],
        ];
    }
}
