<?php

namespace App\Http\Requests\DealerInfo;

use App\Models\Dealer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class UpdateDealerWorkshopHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        $dealer = Dealer::query()->find($this->user()?->dealer_id);

        return $dealer && ($this->user()?->can('update', $dealer) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['carry_over' => $this->boolean('carry_over')]);
    }

    public function rules(): array
    {
        $rules = [
            'week_start' => ['required', 'date_format:Y-m-d'],
            'hours' => ['required', 'array:mon,tue,wed,thu,fri,sat,sun'],
            'carry_over' => ['required', 'boolean'],
        ];

        foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
            $rules["hours.{$day}"] = ['required', 'array:open,closed'];
            $rules["hours.{$day}.open"] = ['required', 'numeric', 'min:0', 'max:24', 'multiple_of:0.25'];
            $rules["hours.{$day}.closed"] = ['required', 'numeric', 'min:0', 'max:24', 'multiple_of:0.25'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('week_start')) {
                return;
            }

            $weekStart = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('week_start'), 'UTC');

            if (! $weekStart || ! $weekStart->isMonday()) {
                $validator->errors()->add('week_start', 'The selected week must start on a Monday.');
            }
        }];
    }
}
