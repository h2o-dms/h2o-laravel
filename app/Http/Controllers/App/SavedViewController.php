<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Views\StoreSavedViewRequest;
use App\Http\Requests\Views\UpdateSavedViewRequest;
use App\ListViews\DealerListViewColumns;
use App\ListViews\ListViewManager;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SavedViewController extends Controller
{
    public function index(ListViewManager $manager): Response
    {
        Gate::authorize('viewAny', SavedView::class);
        $user = request()->user();

        return Inertia::render('App/Views/Index', [
            'listings' => $manager->forManagement($user),
            'users' => User::query()
                ->where('dealer_id', $user->dealer_id)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name']),
            'selected_listing' => request()->string('listing')->value(),
            'store_url' => route('app.views.store'),
        ]);
    }

    public function store(StoreSavedViewRequest $request, DealerListViewColumns $columns): RedirectResponse
    {
        $savedView = DB::transaction(function () use ($columns, $request): SavedView {
            $savedView = SavedView::query()->create([
                ...$request->viewAttributes($columns),
                'dealer_id' => $request->user()->dealer_id,
                'owner_id' => $request->user()->getKey(),
                'is_system' => false,
                'is_default' => false,
                'status' => 'active',
                'legacy_created_by' => (string) $request->user()->getKey(),
                'legacy_section' => $request->validated('listing_key'),
                'legacy_fields' => [],
                'legacy_share' => [],
            ]);

            $this->syncSharedUsers($savedView, $request);

            return $savedView;
        });

        return back()->with('status', "View '{$savedView->title}' created.");
    }

    public function update(UpdateSavedViewRequest $request, int $savedView, DealerListViewColumns $columns): RedirectResponse
    {
        $savedView = $request->savedView();

        DB::transaction(function () use ($columns, $request, $savedView): void {
            $savedView->update($request->viewAttributes($columns));
            $this->syncSharedUsers($savedView, $request);
        });

        return back()->with('status', "View '{$savedView->title}' updated.");
    }

    public function destroy(int $savedView): RedirectResponse
    {
        $savedView = SavedView::query()
            ->where('dealer_id', request()->user()->dealer_id)
            ->findOrFail($savedView);

        Gate::authorize('delete', $savedView);
        $title = $savedView->title;
        $savedView->delete();

        return back()->with('status', "View '{$title}' deleted.");
    }

    private function syncSharedUsers(SavedView $savedView, StoreSavedViewRequest $request): void
    {
        if ($savedView->visibility !== 'selected') {
            $savedView->sharedUsers()->sync([]);

            return;
        }

        $userIds = User::query()
            ->where('dealer_id', $request->user()->dealer_id)
            ->where('status', 'active')
            ->whereIn('id', $request->validated('shared_user_ids', []))
            ->pluck('id');

        $savedView->sharedUsers()->sync($userIds);
    }
}
