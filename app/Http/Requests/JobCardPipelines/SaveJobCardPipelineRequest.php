<?php

namespace App\Http\Requests\JobCardPipelines;

use App\Models\JobCardPipeline;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveJobCardPipelineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', JobCardPipeline::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'is_default' => $this->boolean('is_default'),
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;
        $pipelineId = (int) ($this->route('jobCardPipeline') ?? 0);

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('job_card_pipelines', 'name')
                    ->ignore($pipelineId ?: null)
                    ->where(fn ($query) => $query
                        ->where('dealer_id', $dealerId)
                        ->where('entity', 'jobcard')
                        ->where('status', 'active')),
            ],
            'is_default' => ['required', 'boolean'],
        ];
    }
}
