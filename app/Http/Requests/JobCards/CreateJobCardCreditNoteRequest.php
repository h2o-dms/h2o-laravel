<?php

namespace App\Http\Requests\JobCards;

use Illuminate\Foundation\Http\FormRequest;

final class CreateJobCardCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.job_card_line_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999.999'],
            'lines.*.return_to_stock' => ['required', 'boolean'],
        ];
    }
}
