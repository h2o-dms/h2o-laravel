<?php

namespace App\CustomFields;

use App\Models\CustomField;
use Illuminate\Validation\Rule;

final class DealerCustomFieldManager
{
    /** @return array<int, array<string, mixed>> */
    public function definitions(int $dealerId, string $section, mixed $currentValues = []): array
    {
        $values = is_array($currentValues) ? $currentValues : [];

        return CustomField::query()
            ->where('dealer_id', $dealerId)
            ->where('section', $section)
            ->where('status', 'active')
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(fn (CustomField $field): array => [
                'id' => (int) $field->getKey(),
                'name' => $field->name,
                'type' => $field->type,
                'category' => $field->category,
                'required' => $field->required === 'yes',
                'options' => $this->options($field),
                'value' => $values[$field->name] ?? null,
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    public function rules(int $dealerId, string $section): array
    {
        $rules = ['custom_fields' => ['nullable', 'array']];

        CustomField::query()
            ->where('dealer_id', $dealerId)
            ->where('section', $section)
            ->where('status', 'active')
            ->get()
            ->each(function (CustomField $field) use (&$rules): void {
                $fieldRules = [$field->required === 'yes' ? 'required' : 'nullable'];
                $fieldRules[] = $field->type === 'date' ? 'date' : 'string';

                if ($field->type === 'dropdown') {
                    $fieldRules[] = Rule::in($this->options($field));
                }

                if ($field->type === 'traffic light') {
                    $fieldRules[] = Rule::in(['red', 'amber', 'green']);
                }

                $fieldRules[] = 'max:2000';
                $rules['custom_fields.'.$field->getKey()] = $fieldRules;
            });

        return $rules;
    }

    /** @return array<string, mixed> */
    public function mergeValues(int $dealerId, string $section, mixed $currentValues, mixed $submittedValues): array
    {
        $values = is_array($currentValues) ? $currentValues : [];
        $submitted = is_array($submittedValues) ? $submittedValues : [];

        CustomField::query()
            ->where('dealer_id', $dealerId)
            ->where('section', $section)
            ->where('status', 'active')
            ->get()
            ->each(function (CustomField $field) use (&$values, $submitted): void {
                $value = $submitted[$field->getKey()] ?? null;

                if ($value === null || (is_string($value) && trim($value) === '')) {
                    unset($values[$field->name]);

                    return;
                }

                $values[$field->name] = is_string($value) ? trim($value) : $value;
            });

        return $values;
    }

    /** @return array<int, string> */
    private function options(CustomField $field): array
    {
        return collect($field->options ?? [])
            ->map(function (mixed $option): string {
                if (is_array($option)) {
                    $option = filled($option['value'] ?? null)
                        ? $option['value']
                        : ($option['name'] ?? '');
                }

                return is_scalar($option) ? trim((string) $option) : '';
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
