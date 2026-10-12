<?php

namespace App\Http\Requests\JobCards;

use Illuminate\Foundation\Http\FormRequest;

final class CloseJobCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'closed_work_category_id' => ['nullable', 'integer', 'min:1'],
            'job_card_work_category_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
