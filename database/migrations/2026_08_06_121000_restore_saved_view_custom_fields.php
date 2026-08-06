<?php

use App\ListViews\ListViewRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('views') || ! Schema::hasTable('custom_fields')) {
            return;
        }

        $registry = app(ListViewRegistry::class);

        DB::table('views')
            ->whereNotNull('listing_key')
            ->whereNotNull('legacy_fields')
            ->orderBy('id')
            ->eachById(function (object $view) use ($registry): void {
                if (! $registry->exists($view->listing_key)) {
                    return;
                }

                $legacyFields = $this->decodeArray($view->legacy_fields);

                if ($legacyFields === []) {
                    return;
                }

                $customAliases = DB::table('custom_fields')
                    ->where('dealer_id', $view->dealer_id)
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->get(['id', 'name', 'section'])
                    ->filter(fn (object $field): bool => $registry->canonicalKey($field->section) === $view->listing_key)
                    ->mapWithKeys(fn (object $field): array => [
                        $this->normalizeLabel($field->name) => "custom_field_{$field->id}",
                    ]);

                $columns = collect($legacyFields)
                    ->filter(fn (mixed $field): bool => is_string($field))
                    ->map(function (string $field) use ($customAliases, $registry, $view): ?string {
                        $staticColumn = $registry->normalizeColumns($view->listing_key, [$field]);

                        return $staticColumn[0] ?? $customAliases->get($this->normalizeLabel($field));
                    })
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                if ($columns !== []) {
                    DB::table('views')->where('id', $view->id)->update([
                        'columns' => json_encode($columns, JSON_THROW_ON_ERROR),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('views')) {
            return;
        }

        DB::table('views')
            ->whereNotNull('columns')
            ->orderBy('id')
            ->eachById(function (object $view): void {
                $columns = collect($this->decodeArray($view->columns))
                    ->reject(fn (mixed $column): bool => is_string($column) && str_starts_with($column, 'custom_field_'))
                    ->values()
                    ->all();

                DB::table('views')->where('id', $view->id)->update([
                    'columns' => json_encode($columns, JSON_THROW_ON_ERROR),
                ]);
            });
    }

    /** @return array<int, mixed> */
    private function decodeArray(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function normalizeLabel(string $value): string
    {
        return (string) Str::of($value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->squish();
    }
};
