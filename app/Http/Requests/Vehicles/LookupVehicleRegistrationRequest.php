<?php

namespace App\Http\Requests\Vehicles;

use App\Models\JobCard;
use App\Models\Quote;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LookupVehicleRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->can('create', Vehicle::class) || $user->can('create', JobCard::class)
                || $user->can('create', Quote::class));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'registration' => strtoupper(trim((string) $this->query('registration'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'registration' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9 -]+$/'],
            'vehicle_id' => [
                'nullable',
                'integer',
                Rule::exists('vehicles', 'id')->where('dealer_id', $this->user()->dealer_id),
            ],
        ];
    }
}
