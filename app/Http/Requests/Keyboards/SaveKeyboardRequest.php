<?php

namespace App\Http\Requests\Keyboards;

use App\Models\Keyboard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveKeyboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Keyboard::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('keyboards', 'name')
                    ->ignore((int) ($this->route('keyboard') ?? 0) ?: null)
                    ->where(fn ($query) => $query
                        ->where('dealer_id', $this->user()?->dealer_id)
                        ->where('status', 'active')),
            ],
            'positions' => ['required', 'integer', 'min:1', 'max:500'],
        ];
    }
}
