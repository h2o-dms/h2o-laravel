<?php

namespace App\Http\Requests\DealerInfo;

use App\Models\Dealer;
use Illuminate\Foundation\Http\FormRequest;

final class UploadInvoiceDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $dealer = Dealer::query()->find($this->user()?->dealer_id);

        return $dealer && ($this->user()?->can('update', $dealer) ?? false);
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:25600', 'mimes:pdf'],
        ];
    }
}
