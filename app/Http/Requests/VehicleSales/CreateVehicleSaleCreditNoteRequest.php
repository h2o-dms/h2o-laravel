<?php

namespace App\Http\Requests\VehicleSales;

use Illuminate\Foundation\Http\FormRequest;

final class CreateVehicleSaleCreditNoteRequest extends FormRequest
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
            'lines.*.financial_document_line_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.gross_amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
        ];
    }
}
