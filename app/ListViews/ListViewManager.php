<?php

namespace App\ListViews;

use App\Models\SavedView;
use App\Models\User;
use App\Models\UserViewPreference;
use Illuminate\Support\Collection;

class ListViewManager
{
    public function __construct(
        private readonly ListViewRegistry $registry,
        private readonly DealerListViewColumns $columns,
    ) {}

    /** @return array<string, mixed> */
    public function forListing(User $user, string $listingKey): array
    {
        $default = $this->ensureDefault($user, $listingKey);
        $views = $this->visibleViews($user, $listingKey);
        $selected = $this->selectedView($user, $listingKey, $views) ?? $default;

        return [
            'listing_key' => $listingKey,
            'listing_label' => $this->registry->definition($listingKey)['label'],
            'selected_view_id' => (int) $selected->getKey(),
            'selected_columns' => $this->columnPayload($user, $listingKey, $selected->columns ?? []),
            'views' => $views->map(fn (SavedView $view): array => $this->viewPayload($user, $view))->values(),
            'preference_url' => route('app.views.preference'),
            'manage_url' => route('app.views.index', ['listing' => $listingKey]),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function forManagement(User $user): array
    {
        return collect($this->registry->definitions())
            ->map(function (array $definition, string $listingKey) use ($user): array {
                $this->ensureDefault($user, $listingKey);

                $query = SavedView::query()
                    ->with(['owner:id,name', 'sharedUsers:id,name'])
                    ->where('dealer_id', $user->dealer_id)
                    ->where('listing_key', $listingKey)
                    ->where('status', 'active');

                if (! $user->isDealerAdministrator() && ! $user->isSuperAdmin()) {
                    $query->visibleTo($user);
                }

                return [
                    'key' => $listingKey,
                    'label' => $definition['label'],
                    'columns' => $this->columns->available((int) $user->dealer_id, $listingKey),
                    'views' => $query
                        ->orderByDesc('is_default')
                        ->orderBy('title')
                        ->get()
                        ->map(fn (SavedView $view): array => $this->viewPayload($user, $view, true))
                        ->values(),
                ];
            })
            ->values()
            ->all();
    }

    public function ensureDefault(User $user, string $listingKey): SavedView
    {
        $this->registry->definition($listingKey);

        $default = SavedView::query()
            ->where('dealer_id', $user->dealer_id)
            ->where('listing_key', $listingKey)
            ->where('is_default', true)
            ->where('status', 'active')
            ->orderByDesc('is_system')
            ->first();

        if ($default !== null) {
            return $default;
        }

        return SavedView::query()->create([
            'dealer_id' => $user->dealer_id,
            'owner_id' => null,
            'title' => 'Standard View',
            'listing_key' => $listingKey,
            'columns' => $this->registry->defaultColumns($listingKey),
            'visibility' => 'dealer',
            'is_system' => true,
            'is_default' => true,
            'status' => 'active',
            'legacy_created_by' => 'System',
            'legacy_section' => $listingKey,
            'legacy_fields' => [],
            'legacy_share' => [],
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $legacyValues
     * @return array<string, string|null>
     */
    public function customValues(User $user, string $listingKey, ?array $legacyValues): array
    {
        return $this->columns->values((int) $user->dealer_id, $listingKey, $legacyValues);
    }

    /** @return Collection<int, SavedView> */
    private function visibleViews(User $user, string $listingKey): Collection
    {
        return SavedView::query()
            ->with('owner:id,name')
            ->visibleTo($user)
            ->where('listing_key', $listingKey)
            ->orderByDesc('is_default')
            ->orderBy('title')
            ->get();
    }

    /** @param Collection<int, SavedView> $views */
    private function selectedView(User $user, string $listingKey, Collection $views): ?SavedView
    {
        $viewId = UserViewPreference::query()
            ->where('user_id', $user->getKey())
            ->where('listing_key', $listingKey)
            ->value('view_id');

        return $viewId ? $views->firstWhere('id', (int) $viewId) : null;
    }

    /** @return array<string, mixed> */
    private function viewPayload(User $user, SavedView $view, bool $includeDetails = false): array
    {
        $payload = [
            'id' => (int) $view->getKey(),
            'title' => $view->title,
            'listing_key' => $view->listing_key,
            'visibility' => $view->visibility,
            'is_system' => (bool) $view->is_system,
            'is_default' => (bool) $view->is_default,
            'is_owner' => (int) $view->owner_id === (int) $user->getKey(),
            'owner_name' => $view->owner?->name,
            'can_edit' => $user->can('update', $view),
            'can_delete' => $user->can('delete', $view),
        ];

        if ($includeDetails) {
            $payload['columns'] = $this->columns->normalize(
                (int) $view->dealer_id,
                $view->listing_key,
                $view->columns ?? [],
            );
            $payload['shared_user_ids'] = $view->sharedUsers
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values();
            $payload['update_url'] = route('app.views.update', $view);
            $payload['delete_url'] = route('app.views.destroy', $view);
        }

        return $payload;
    }

    /**
     * @param  array<int, mixed>  $columns
     * @return array<int, array{key:string, label:string, group:string}>
     */
    private function columnPayload(User $user, string $listingKey, array $columns): array
    {
        $normalized = $this->columns->normalize((int) $user->dealer_id, $listingKey, $columns);

        if ($normalized === []) {
            $normalized = $this->registry->defaultColumns($listingKey);
        }

        $available = collect($this->columns->available((int) $user->dealer_id, $listingKey))->keyBy('key');

        return collect($normalized)
            ->map(fn (string $key): ?array => $available->get($key))
            ->filter()
            ->values()
            ->all();
    }
}
