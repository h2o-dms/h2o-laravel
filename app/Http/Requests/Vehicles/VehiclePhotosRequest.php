<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VehiclePhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageUploader', Vehicle::query()->forCurrentDealer()->findOrFail($this->route('vehicle')));
    }

    public function rules(): array
    {
        if ($this->isMethod('POST')) {
            return ['photos' => ['required', 'array', 'min:1', 'max:20'],
                'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=12000,max_height=12000']];
        }

        return ['revision' => ['required', 'string', 'size:64'], 'names' => ['present', 'array', 'max:100'],
            'names.*' => ['required', 'string', 'max:2048', 'distinct'],
            'operation' => ['required', Rule::in(['order', 'remove'])]];
    }
}
