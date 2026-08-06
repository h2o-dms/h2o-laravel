<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

class ArchiveVehicleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => trim((string) $this->input('reason')),
        ]);
    }

    public function authorize(): bool
    {
        $vehicle = Vehicle::query()
            ->forCurrentDealer()
            ->find((int) $this->route('vehicle'));

        return $vehicle !== null
            && ($this->user()?->can('archive', $vehicle) ?? false);
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:100'],
        ];
    }
}
