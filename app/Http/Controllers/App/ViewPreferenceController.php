<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Views\UpdateViewPreferenceRequest;
use App\Models\SavedView;
use App\Models\UserViewPreference;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ViewPreferenceController extends Controller
{
    public function update(UpdateViewPreferenceRequest $request): RedirectResponse
    {
        $listingKey = $request->validated('listing_key');
        $viewId = $request->validated('view_id');

        if ($viewId === null) {
            UserViewPreference::query()
                ->where('user_id', $request->user()->getKey())
                ->where('listing_key', $listingKey)
                ->delete();

            return back();
        }

        $savedView = SavedView::query()
            ->visibleTo($request->user())
            ->where('listing_key', $listingKey)
            ->findOrFail($viewId);

        Gate::authorize('view', $savedView);

        UserViewPreference::query()->updateOrCreate(
            [
                'user_id' => $request->user()->getKey(),
                'listing_key' => $listingKey,
            ],
            ['view_id' => $savedView->getKey()],
        );

        return back();
    }
}
