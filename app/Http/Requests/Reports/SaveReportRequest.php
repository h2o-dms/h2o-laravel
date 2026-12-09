<?php

namespace App\Http\Requests\Reports;

use App\Models\Report;
use App\Models\User;
use App\Reports\ReportCatalog;
use App\Reports\ReportRuleCatalog;
use App\Reports\ReportSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $reportId = (int) ($this->route('report') ?: 0);
        if ($reportId === 0) {
            return $this->user()?->can('create', Report::class) ?? false;
        }
        $report = Report::query()->where('dealer_id', $this->user()?->dealer_id)->find($reportId);

        return $report && ($this->user()?->can('update', $report) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $fields = array_filter((array) $this->input('fields', []));
        if ($fields === array_filter($fields, 'is_string')) {
            $fields = array_unique($fields);
        }

        $this->merge([
            'title' => trim((string) $this->input('title')),
            'description' => trim((string) $this->input('description')),
            'fields' => array_values($fields),
            'rules' => array_values((array) $this->input('rules', [])),
            'share' => array_values(array_filter(array_map('intval', (array) $this->input('share', [])))),
        ]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'section' => ['required', Rule::enum(ReportSection::class)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'fields' => ['required', 'array', 'min:1', 'max:100'],
            'fields.*' => ['required', 'string', 'max:255', 'distinct'],
            'rules' => ['array', 'max:30'],
            'rules.*.field' => ['required', 'string', 'max:255'],
            'rules.*.operator' => ['required', Rule::in(['=', '!=', '<', '<=', '>', '>=', 'contains', 'not_contains'])],
            'rules.*.value' => ['required'],
            'rules.*.boolean' => ['required', Rule::in(['and', 'or'])],
            'share' => ['array'],
            'share.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $section = ReportSection::tryFrom((string) $this->input('section'));
            if (! $section || ! $this->user()) {
                return;
            }
            $catalog = app(ReportCatalog::class);
            $available = collect(app(ReportRuleCatalog::class)->decorate(
                $section,
                (int) $this->user()->dealer_id,
                $catalog->fields($section, (int) $this->user()->dealer_id),
            ))->keyBy('key');
            $reportId = (int) ($this->route('report') ?: 0);
            $existingFields = collect();
            if ($reportId > 0) {
                $storedReport = Report::query()->where('dealer_id', $this->user()->dealer_id)
                    ->whereKey($reportId)->first();
                if ($storedReport?->section !== $section->value) {
                    $validator->errors()->add('section', 'The section of an existing report cannot be changed.');
                }
                $existingFields = collect((array) ($storedReport?->fields ?? []))->map(
                    fn (mixed $field): ?string => is_scalar($field)
                        ? ($catalog->resolve($section, (int) $this->user()->dealer_id, (string) $field)['key'] ?? null)
                        : null,
                )->filter();
            }
            foreach ((array) $this->input('fields', []) as $index => $field) {
                if (! is_string($field)) {
                    continue;
                }
                $definition = $catalog->resolve($section, (int) $this->user()->dealer_id, $field);
                if (! $definition || (! ($definition['selectable'] ?? true) && ! $existingFields->contains($definition['key']))) {
                    $validator->errors()->add("fields.{$index}", 'This field is not available for the selected section.');
                }
            }
            foreach ((array) $this->input('rules', []) as $index => $rule) {
                $definition = $available->get((string) ($rule['field'] ?? ''));
                if (! $definition || ! $definition['filterable']) {
                    $validator->errors()->add("rules.{$index}.field", 'This rule field is not available for the selected section.');

                    continue;
                }
                if (! in_array($rule['operator'] ?? '', $definition['rule_operators'], true)) {
                    $validator->errors()->add("rules.{$index}.operator", 'This operator is not valid for the selected field.');
                }
                $allowedValues = collect($definition['rule_options'])->pluck('value')->map(fn (mixed $value): string => (string) $value);
                if ($allowedValues->isNotEmpty()) {
                    foreach ((array) ($rule['value'] ?? []) as $value) {
                        if (! $allowedValues->contains((string) $value)) {
                            $validator->errors()->add("rules.{$index}.value", 'One or more selected values are invalid.');
                            break;
                        }
                    }
                }
            }
            if ($this->input('share')) {
                $valid = User::query()->where('dealer_id', $this->user()->dealer_id)
                    ->whereIn('id', $this->input('share'))->count();
                if ($valid !== count($this->input('share'))) {
                    $validator->errors()->add('share', 'Every shared user must belong to this dealer.');
                }
            }
        }];
    }
}
