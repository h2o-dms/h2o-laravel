<?php

namespace App\Http\Requests\Views;

use App\Models\SavedView;

class UpdateSavedViewRequest extends StoreSavedViewRequest
{
    private ?SavedView $savedView = null;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->savedView()) ?? false;
    }

    public function savedView(): SavedView
    {
        return $this->savedView ??= SavedView::query()
            ->where('dealer_id', $this->user()?->dealer_id)
            ->findOrFail((int) $this->route('savedView'));
    }
}
