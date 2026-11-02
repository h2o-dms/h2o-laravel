<?php

namespace App\Http\Requests\JobCardPipelines;

use App\ListViews\ListSorting;
use App\Models\JobCardPipeline;
use Illuminate\Foundation\Http\FormRequest;

final class JobCardPipelineIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', JobCardPipeline::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'job_status' => ['nullable', 'in:active,closed'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('job_card_pipelines', ['name', 'newest', 'usage'])],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ];
    }
}
