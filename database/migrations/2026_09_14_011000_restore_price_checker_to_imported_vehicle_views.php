<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('views')) {
            return;
        }

        DB::table('views')
            ->where('listing_key', 'vehicles')
            ->where('legacy_fields', 'like', '%Price Checker%')
            ->orderBy('id')
            ->chunkById(100, function ($views): void {
                foreach ($views as $view) {
                    $columns = json_decode((string) $view->columns, true);
                    $columns = is_array($columns) ? array_values($columns) : [];

                    if (in_array('price_checker', $columns, true)) {
                        continue;
                    }

                    $statusIndex = array_search('status', $columns, true);
                    $insertAt = $statusIndex === false ? count($columns) : $statusIndex + 1;
                    array_splice($columns, $insertAt, 0, ['price_checker']);

                    DB::table('views')->where('id', $view->id)->update([
                        'columns' => json_encode($columns, JSON_UNESCAPED_SLASHES),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Imported views keep the field selected by their original configuration.
    }
};
