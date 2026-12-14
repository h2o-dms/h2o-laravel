<?php

namespace App\Http\Requests\Automations;

use App\Automations\AutomationCatalog;
use App\Models\Automation;
use App\Models\Cost;
use App\Models\EmailTemplate;
use App\Models\JobCardTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveAutomationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $id = (int) ($this->route('automation') ?: 0);
        if ($id === 0) {
            return $this->user()?->can('create', Automation::class) ?? false;
        }

        $automation = Automation::query()->where('dealer_id', $this->user()?->dealer_id)->find($id);

        return $automation && ($this->user()?->can('update', $automation) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'section' => strtolower(trim((string) $this->input('section'))),
            'rules' => array_values((array) $this->input('rules', [])),
            'actions' => array_values((array) $this->input('actions', [])),
        ]);
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'section' => ['required', Rule::in(['stock', 'workshop scheduler'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'rules' => ['array', 'max:20'],
            'rules.*.title' => ['required', 'string', 'max:100'],
            'rules.*.option' => ['required', Rule::in(['=', '!=', '<', '<=', '>', '>='])],
            'rules.*.value' => ['required'],
            'rules.*.condition' => ['required', Rule::in(['and', 'or'])],
            'actions' => ['array', 'max:20'],
            'actions.*.title' => ['required', 'string', 'max:100'],
            'actions.*.value' => ['required'],
            'actions.*.sender' => ['nullable', 'string', 'max:15'],
            'actions.*.timing' => ['nullable', Rule::in(['', 'immediately', 'morning of', 'day before', '2 days before', '1 week before'])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->user()) {
                return;
            }

            $section = (string) $this->input('section');
            $catalog = app(AutomationCatalog::class);
            $ruleDefinitions = collect($catalog->rules($section, (int) $this->user()->dealer_id))->keyBy('title');
            $actionDefinitions = collect($catalog->actions($section, (int) $this->user()->dealer_id))->keyBy('title');
            $automationId = (int) ($this->route('automation') ?: 0);
            if ($automationId > 0 && Automation::query()->where('dealer_id', $this->user()->dealer_id)
                ->whereKey($automationId)->value('section') !== $section) {
                $validator->errors()->add('section', 'The section of an existing automation cannot be changed.');
            }

            foreach ((array) $this->input('rules', []) as $index => $rule) {
                $definition = $ruleDefinitions->get($rule['title'] ?? '');
                if (! $definition || ! in_array($rule['option'] ?? '', $definition['operators'], true)) {
                    $validator->errors()->add("rules.{$index}.title", 'This rule is not available for the selected section.');

                    continue;
                }
                if ($definition['type'] === 'number' && ! is_numeric($rule['value'] ?? null)) {
                    $validator->errors()->add("rules.{$index}.value", 'Enter a valid number.');
                }
                $allowed = collect($definition['values'] ?? [])->pluck('value')->map(fn (mixed $value): string => (string) $value);
                if ($allowed->isNotEmpty() && ! $allowed->contains((string) ($rule['value'] ?? ''))) {
                    $validator->errors()->add("rules.{$index}.value", 'The selected value is not available for this dealer.');
                }
            }

            foreach ((array) $this->input('actions', []) as $index => $action) {
                $definition = $actionDefinitions->get($action['title'] ?? '');
                if (! $definition) {
                    $validator->errors()->add("actions.{$index}.title", 'This action is not available for the selected section.');

                    continue;
                }
                if (! collect($definition['values'])->pluck('value')->map(fn (mixed $value): string => (string) $value)
                    ->contains((string) ($action['value'] ?? ''))) {
                    $validator->errors()->add("actions.{$index}.value", 'The selected item is not available for this dealer.');
                }
                if (! $definition['hasTiming'] && filled($action['timing'] ?? null)) {
                    $validator->errors()->add("actions.{$index}.timing", 'Timing is not supported by this action.');
                }
                $model = match ($action['title']) {
                    'Add Cost' => Cost::class,
                    'Add Job Card' => JobCardTemplate::class,
                    'Send Email', 'Send Text Message' => EmailTemplate::class,
                    default => null,
                };
                if (isset($definition['senders']) && ! in_array($action['sender'] ?? '', array_column($definition['senders'], 'value'), true)) {
                    $validator->errors()->add("actions.{$index}.sender", 'Choose an active SMS sender for this dealer.');
                }
                if ($model && ! $model::query()->where('dealer_id', $this->user()->dealer_id)
                    ->where('status', 'active')->whereKey((int) $action['value'])->exists()) {
                    $validator->errors()->add("actions.{$index}.value", 'The selected item is not active for this dealer.');
                }
            }

            if ($this->input('status') === 'active' && count((array) $this->input('actions', [])) === 0) {
                $validator->errors()->add('actions', 'An active automation must have at least one action.');
            }
        }];
    }
}
