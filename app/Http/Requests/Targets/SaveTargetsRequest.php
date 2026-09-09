<?php

namespace App\Http\Requests\Targets;

use App\Models\Target;
use App\Targets\TargetMetric;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveTargetsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $targets = collect($this->input('targets', []))->map(function (mixed $target): mixed {
            if (! is_array($target)) {
                return $target;
            }

            $target['user_id'] = ((int) ($target['user_id'] ?? 0)) ?: null;

            if (is_string($target['value'] ?? null)) {
                $target['value'] = str_replace(',', '', $target['value']);
            }

            return $target;
        })->all();

        $this->merge(['targets' => $targets]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', Target::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'field_id' => ['required', 'integer', Rule::in(TargetMetric::ids())],
            'targets' => ['required', 'array', 'min:1', 'max:5000'],
            'targets.*.month' => ['required', 'integer', 'between:1,12'],
            'targets.*.user_id' => ['nullable', 'integer', 'min:1'],
            'targets.*.split_id' => ['required', 'integer', 'min:0'],
            'targets.*.value' => ['required', 'numeric', 'between:0,99999999.99'],
        ];
    }
}
