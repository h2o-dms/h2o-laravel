<?php

namespace App\Http\Requests\CustomFields;

use App\Models\CustomCategory;
use App\Models\CustomField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveCustomFieldRequest extends FormRequest
{
    public const SECTIONS = [
        'contacts' => 'Contacts',
        'current stock' => 'Current Stock',
        'parts' => 'Parts',
        'sold cars' => 'Sold Cars',
        'lead manager' => 'Lead Manager',
    ];

    public const TYPES = [
        'text' => 'Text',
        'date' => 'Date',
        'dropdown' => 'Dropdown',
        'traffic light' => 'Traffic Light',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('create', CustomField::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $options = $this->input('options', []);

        if (is_string($options)) {
            $options = preg_split('/\r\n|\r|\n/', $options) ?: [];
        }

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'section' => mb_strtolower(trim((string) $this->input('section'))),
            'type' => mb_strtolower(trim((string) $this->input('type'))),
            'category' => trim((string) $this->input('category')) ?: 'General',
            'required' => $this->boolean('required'),
            'options' => collect($options)->map(fn (mixed $option): string => trim((string) $option))->filter()->unique()->values()->all(),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'section' => ['required', Rule::in(array_keys(self::SECTIONS))],
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'category' => ['required', 'string', 'max:100'],
            'required' => ['required', 'boolean'],
            'options' => ['array', 'max:100'],
            'options.*' => ['string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $existing = CustomField::query()->forDealer($this->user()->dealer_id)->find((int) $this->route('customField'));
            if ($existing?->category !== $this->input('category') && CustomCategory::query()->forDealer($this->user()->dealer_id)
                ->where('category', $this->input('category'))->where('status', '!=', 'active')->exists()) {
                $validator->errors()->add('category', 'Choose an active custom field group.');
            }
            if ($this->input('type') === 'dropdown' && count($this->input('options', [])) === 0) {
                $validator->errors()->add('options', 'Add at least one dropdown option.');
            }

            $fieldId = (int) ($this->route('customField') ?: 0);
            $duplicate = CustomField::query()
                ->where('dealer_id', $this->user()->dealer_id)
                ->where('section', $this->input('section'))
                ->where('status', 'active')
                ->when($fieldId > 0, fn ($query) => $query->whereKeyNot($fieldId))
                ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $this->input('name'))])
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('name', 'An active field with this name already exists in this section.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function attributesForModel(): array
    {
        return [
            ...$this->safe()->only(['name', 'section', 'type', 'category', 'options']),
            'required' => $this->boolean('required') ? 'yes' : 'no',
        ];
    }
}
