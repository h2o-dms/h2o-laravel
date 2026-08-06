<?php

namespace App\Http\Requests\Views;

use App\ListViews\ListViewRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateViewPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessApp() ?? false;
    }

    public function rules(ListViewRegistry $registry): array
    {
        return [
            'listing_key' => ['required', 'string', Rule::in($registry->keys())],
            'view_id' => ['nullable', 'integer'],
        ];
    }
}
