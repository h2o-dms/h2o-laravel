<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Vehicle;
use App\Vehicles\VehicleWebsiteData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateVehicleWebsiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->vehicle());
    }

    public function vehicle(): Vehicle
    {
        return once(fn () => Vehicle::query()->forCurrentDealer()->with('extra')->findOrFail($this->route('vehicle')));
    }

    public function rules(): array
    {
        $ids = collect(VehicleWebsiteData::featureOptions($this->vehicle()))->flatMap(fn ($group) => $group['features'])->pluck('id')->all();

        return [
            'salesperson_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::prohibitedIf(fn () => ! VehicleWebsiteData::hasStockApi((int) $this->vehicle()->dealer_id)),
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('dealer_id', $this->vehicle()->dealer_id)
                    ->where('status', 'active')->whereIn('type', ['sales executive', 'sales manager'])),
            ],
            'retail_price' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'price_including_vat' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'derivative' => ['sometimes', 'nullable', 'string', 'max:255'], 'engine_cc' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body_type' => ['sometimes', 'nullable', 'string', 'max:255'], 'fuel_type' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'feature_ids' => ['sometimes', 'array', 'max:200'], 'feature_ids.*' => ['integer', 'distinct', Rule::in($ids)],
            'highlight_ids' => ['sometimes', 'array', 'max:5'], 'highlight_ids.*' => ['integer', 'distinct', Rule::in($ids)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $api = $this->vehicle()->extra?->vehicle_api ?? [];
            foreach (['derivative' => 'trim', 'engine_cc' => 'engine size', 'body_type' => 'body type', 'fuel_type' => 'fuel type'] as $key => $column) {
                if ($this->has($key)) {
                    if ($this->input($key) === null || $this->input($key) === '') {
                        unset($api[$column]);
                    } elseif (is_string($this->input($key))) {
                        $api[$column] = $this->input($key);
                    }
                }
            }
            if (mb_strlen(json_encode($api)) > 400) {
                $validator->errors()->add('derivative', 'Website vehicle specifications must fit within 400 characters in total.');
            }
            if (! $this->hasAny(['feature_ids', 'highlight_ids'])) {
                return;
            }
            $features = $this->input('feature_ids', VehicleWebsiteData::featureIds($this->vehicle()->extra?->features));
            $highlights = $this->input('highlight_ids', VehicleWebsiteData::featureIds($this->vehicle()->extra?->exciting_features));
            if (is_array($features) && is_array($highlights) && array_diff($highlights, $features)) {
                $validator->errors()->add('highlight_ids', 'Choose price hanger highlights from the selected vehicle features.');
            }
        }];
    }
}
