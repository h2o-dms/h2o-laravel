<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateDefaultViews(function (array $columns): array {
            if (in_array('price_checker', $columns, true)) {
                return $columns;
            }

            $statusIndex = array_search('status', $columns, true);
            $insertAt = $statusIndex === false ? count($columns) : $statusIndex + 1;
            array_splice($columns, $insertAt, 0, ['price_checker']);

            return $columns;
        });
    }

    public function down(): void
    {
        $this->updateDefaultViews(
            fn (array $columns): array => array_values(array_filter(
                $columns,
                fn (mixed $column): bool => $column !== 'price_checker',
            )),
        );
    }

    /** @param callable(array<int, mixed>): array<int, mixed> $update */
    private function updateDefaultViews(callable $update): void
    {
        if (! Schema::hasTable('views')) {
            return;
        }

        DB::table('views')
            ->where('listing_key', 'vehicles')
            ->where('is_system', true)
            ->where('is_default', true)
            ->orderBy('id')
            ->chunkById(100, function ($views) use ($update): void {
                foreach ($views as $view) {
                    $columns = json_decode((string) $view->columns, true);
                    $columns = is_array($columns) ? array_values($columns) : [];

                    DB::table('views')->where('id', $view->id)->update([
                        'columns' => json_encode($update($columns), JSON_UNESCAPED_SLASHES),
                    ]);
                }
            });
    }
};
