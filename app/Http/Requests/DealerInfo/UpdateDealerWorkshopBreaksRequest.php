<?php

namespace App\Http\Requests\DealerInfo;

use App\Models\Dealer;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateDealerWorkshopBreaksRequest extends FormRequest
{
    public function authorize(): bool
    {
        $dealer = Dealer::query()->find($this->user()?->dealer_id);

        return $dealer && ($this->user()?->can('update', $dealer) ?? false);
    }

    public function rules(): array
    {
        return [
            'breaks' => ['present', 'array', 'max:100'],
            'breaks.*.day' => ['required', 'integer', 'between:1,7'],
            'breaks.*.start_time' => ['required', 'date_format:H:i'],
            'breaks.*.end_time' => ['required', 'date_format:H:i', 'after:breaks.*.start_time'],
        ];
    }
}
