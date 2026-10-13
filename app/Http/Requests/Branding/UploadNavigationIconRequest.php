<?php

namespace App\Http\Requests\Branding;

use App\Models\Dealer;
use Illuminate\Foundation\Http\FormRequest;

final class UploadNavigationIconRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->routeIs('admin.*')) {
            return $this->user('admin')?->hasAdminPermission('branding.manage') ?? false;
        }
        $dealer = Dealer::query()->find($this->user()?->dealer_id);

        return $dealer && ($this->user()?->can('update', $dealer) ?? false);
    }

    public function rules(): array
    {
        return ['file' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048',
            'dimensions:min_width=64,min_height=64,max_width=2048,max_height=2048']];
    }
}
