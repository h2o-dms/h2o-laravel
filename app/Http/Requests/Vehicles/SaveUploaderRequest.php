<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Keyboard;
use App\Models\VehicleExtra;
use App\Vehicles\VehicleStatus;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveUploaderRequest extends UpdateVehicleWebsiteRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageUploader', $this->vehicle());
    }

    protected function prepareForValidation(): void
    {
        if (in_array($this->input('salesperson_id'), [0, '0'], true)) {
            $this->merge(['salesperson_id' => null]);
        }
        if ($this->has('chassis')) {
            $this->merge(['chassis' => strtoupper(preg_replace('/\s+/', '', trim((string) $this->input('chassis'))))]);
        }
    }

    public function rules(): array
    {
        $dealer = (int) $this->user()->dealer_id;
        $vehicle = $this->vehicle();

        return parent::rules() + [
            'advertise' => ['sometimes', 'required', 'boolean'],
            'chassis' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('vehicles', 'chassis')->ignore($vehicle->id)
                ->where(fn ($query) => $query->where('dealer_id', $dealer)->whereIn('status', VehicleStatus::inventoryCycleValues()))],
            'colour' => ['sometimes', 'nullable', 'string', 'max:255'],
            'odometer' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999999999'],
            'transmission' => ['sometimes', 'nullable', 'string', 'max:11'],
            'doors' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99'],
            'seats' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99'],
            'owners' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99'],
            'emissions' => ['sometimes', 'nullable', 'string', 'max:11'],
            'first_reg' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
            'original_registration' => ['sometimes', 'nullable', 'string', 'max:255'],
            'salesperson_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q->where('dealer_id', $dealer)
                ->where(fn ($q) => $q->where('id', $vehicle->salesperson_id)->orWhere(fn ($q) => $q->where('status', 'active')
                    ->where(fn ($q) => $q->whereIn('permissions', ['sales executive', 'sales manager', 'salesperson', 'administrator', 'super admin'])
                        ->orWhereIn('type', ['sales executive', 'sales manager', 'salesperson'])))))],
            'key_location' => ['sometimes', 'nullable', 'integer', Rule::exists('keyboards', 'id')->where(fn ($q) => $q->where('dealer_id', $dealer)
                ->where(fn ($q) => $q->where('status', 'active')->orWhere('id', $vehicle->extra?->key_location)))],
            'key_position' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'finance_deposit' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'apr_id' => ['sometimes', 'nullable', 'integer', Rule::exists('aprs', 'id')],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($this->hasAny(['finance_deposit', 'retail_price', 'apr_id'])) {
                $deposit = $this->input('finance_deposit', $this->vehicle()->extra?->finance_option_api['finance deposit'] ?? 0);
                $price = $this->input('retail_price', $this->vehicle()->sticker_price);
                if (is_numeric($deposit) && is_numeric($price) && (float) $deposit > (float) $price) {
                    $validator->errors()->add('finance_deposit', 'The deposit cannot exceed the retail price.');
                }
            }
            if (! $this->hasAny(['key_location', 'key_position']) || $validator->errors()->hasAny(['key_location', 'key_position'])) {
                return;
            }
            $board = (int) $this->input('key_location', $this->vehicle()->extra?->key_location);
            $position = (int) $this->input('key_position', $this->vehicle()->extra?->key_position);
            $keyboard = $board ? Keyboard::query()->where('dealer_id', $this->user()->dealer_id)->find($board) : null;
            if (($board > 0) !== ($position > 0) || ($board && (! $keyboard || $position > $keyboard->positions))) {
                $validator->errors()->add('key_position', 'Choose a valid key board and position.');
            } elseif ($board && VehicleExtra::query()->where('key_location', $board)->where('key_position', $position)
                ->whereKeyNot($this->vehicle()->id)->whereHas('vehicle', fn ($q) => $q->where('dealer_id', $this->user()->dealer_id)
                ->whereIn('status', VehicleStatus::inventoryCycleValues()))->exists()) {
                $validator->errors()->add('key_position', 'This key position is already occupied.');
            }
        }];
    }
}
