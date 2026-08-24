<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SavePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->hasAdminPermission('plans.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $features = collect(preg_split('/\R/', (string) $this->input('features')))
            ->map(fn (string $feature): string => trim($feature))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $this->merge([
            'product' => trim((string) $this->input('product')),
            'nickname' => trim((string) $this->input('nickname')),
            'description' => trim((string) $this->input('description')),
            'currency' => strtolower(trim((string) $this->input('currency'))),
            'features_list' => $features,
        ]);
    }

    public function rules(): array
    {
        return [
            'product' => ['required', 'string', 'max:100'],
            'nickname' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'features_list' => ['array', 'max:50'],
            'features_list.*' => ['string', 'max:255'],
            'interval' => ['required', Rule::in(['month', 'year', 'one_time'])],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'currency' => ['required', Rule::in(['eur', 'gbp', 'usd'])],
            'status' => ['required', Rule::in(['active', 'archived'])],
        ];
    }
}
