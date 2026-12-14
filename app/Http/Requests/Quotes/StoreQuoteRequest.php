<?php

namespace App\Http\Requests\Quotes;

use App\Models\Quote;
use App\Quotes\QuoteLineType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Quote::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->quoteRules() + ['health_check_job_id' => ['nullable', 'integer', 'min:1']];
    }

    /** @return array<string, mixed> */
    public function quoteRules(): array
    {
        return [
            'type' => ['sometimes', 'required', 'in:sales,service'],
            'trade_in' => ['nullable', 'array:reg,make,model,derivative,chassis,colour,engine,body,fuel,year,mileage,odometer_type,firstReg,nctExpiry,emissions,doors,seats,transmission,bhp,mpg,owners,previousReg,roadTax,taxClass,value'],
            'trade_in.reg' => ['required_with:trade_in', 'string', 'max:20', 'regex:/^[A-Za-z0-9 -]+$/'],
            'trade_in.make' => ['nullable', 'string', 'max:100'],
            'trade_in.model' => ['nullable', 'string', 'max:100'],
            'trade_in.derivative' => ['nullable', 'string', 'max:255'],
            'trade_in.chassis' => ['nullable', 'string', 'max:100'],
            'trade_in.colour' => ['nullable', 'string', 'max:100'],
            'trade_in.engine' => ['nullable', 'string', 'max:10'],
            'trade_in.body' => ['nullable', 'string', 'max:100'],
            'trade_in.fuel' => ['nullable', 'string', 'max:100'],
            'trade_in.year' => ['nullable', 'integer', 'between:0,9999'],
            'trade_in.mileage' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'trade_in.odometer_type' => ['nullable', 'in:km,miles'],
            'trade_in.firstReg' => ['nullable', 'date_format:Y-m-d'],
            'trade_in.nctExpiry' => ['nullable', 'date_format:Y-m-d'],
            'trade_in.value' => ['nullable', 'decimal:0,2', 'between:0,99999999.99'],
            'trade_in.emissions' => ['nullable', 'numeric', 'min:0'],
            'trade_in.doors' => ['nullable', 'integer', 'between:0,20'],
            'trade_in.seats' => ['nullable', 'integer', 'between:0,100'],
            'trade_in.transmission' => ['nullable', 'string', 'max:100'],
            'trade_in.bhp' => ['nullable', 'integer', 'min:0'],
            'trade_in.mpg' => ['nullable', 'numeric', 'min:0'],
            'trade_in.owners' => ['nullable', 'integer', 'min:0'],
            'trade_in.previousReg' => ['nullable', 'string', 'max:100'],
            'trade_in.roadTax' => ['nullable', 'string', 'max:4'],
            'trade_in.taxClass' => ['nullable', 'string', 'max:100'],
            'lead_id' => ['required_without:contact_id', 'nullable', 'integer'],
            'contact_id' => ['required_without:lead_id', 'prohibits:lead_id', 'nullable', 'integer'],
            'document_date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'apr_id' => ['nullable', 'integer', 'exists:aprs,id'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.item_type' => ['required', Rule::enum(QuoteLineType::class)],
            'lines.*.item_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.item_code' => ['nullable', 'string', 'max:255'],
            'lines.*.description' => ['required', 'string', 'max:1000'],
            'lines.*.additional_description' => ['nullable', 'string', 'max:10000'],
            'lines.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:999999.999'],
            'lines.*.unit_price_net' => ['required', 'decimal:0,2', 'between:-999999999999.99,999999999999.99'],
            'lines.*.discount_rate' => ['required', 'decimal:0,2', 'between:0,100'],
            'lines.*.vat_type_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.health_severity' => ['nullable', Rule::in(['amber', 'red'])],
            'lines.*.vat_rate' => ['required', 'decimal:0,2', 'between:0,100'],
        ];
    }
}
