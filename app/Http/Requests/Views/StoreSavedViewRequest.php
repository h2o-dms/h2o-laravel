<?php

namespace App\Http\Requests\Views;

use App\ListViews\DealerListViewColumns;
use App\ListViews\ListViewRegistry;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSavedViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SavedView::class) ?? false;
    }

    public function rules(ListViewRegistry $registry): array
    {
        return [
            'title' => ['required', 'string', 'max:80'],
            'listing_key' => ['required', 'string', Rule::in($registry->keys())],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*' => ['required', 'string', 'distinct'],
            'visibility' => ['required', Rule::in(['private', 'dealer', 'selected'])],
            'shared_user_ids' => ['nullable', 'array'],
            'shared_user_ids.*' => ['integer', 'distinct'],
        ];
    }

    public function after(ListViewRegistry $registry, DealerListViewColumns $availableColumns): array
    {
        return [
            function (Validator $validator) use ($availableColumns, $registry): void {
                if (! $registry->exists((string) $this->input('listing_key'))) {
                    return;
                }

                $columns = $this->input('columns', []);
                $normalized = $availableColumns->normalize(
                    (int) $this->user()->dealer_id,
                    (string) $this->input('listing_key'),
                    $columns,
                );

                if (count($normalized) !== count($columns)) {
                    $validator->errors()->add('columns', 'One or more selected columns are not available for this listing.');
                }

                if ($this->input('visibility') === 'selected' && $this->input('shared_user_ids', []) === []) {
                    $validator->errors()->add('shared_user_ids', 'Select at least one user for this visibility.');
                }

                $sharedUserIds = collect($this->input('shared_user_ids', []))
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values();

                if ($sharedUserIds->isNotEmpty()) {
                    $validUsers = User::query()
                        ->where('dealer_id', $this->user()?->dealer_id)
                        ->where('status', 'active')
                        ->whereIn('id', $sharedUserIds)
                        ->count();

                    if ($validUsers !== $sharedUserIds->count()) {
                        $validator->errors()->add('shared_user_ids', 'Every shared user must be active and belong to this dealer.');
                    }
                }
            },
        ];
    }

    /** @return array<string, mixed> */
    public function viewAttributes(DealerListViewColumns $columns): array
    {
        return [
            'title' => trim((string) $this->validated('title')),
            'listing_key' => $this->validated('listing_key'),
            'columns' => $columns->normalize(
                (int) $this->user()->dealer_id,
                $this->validated('listing_key'),
                $this->validated('columns'),
            ),
            'visibility' => $this->validated('visibility'),
        ];
    }
}
