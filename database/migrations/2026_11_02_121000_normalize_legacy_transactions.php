<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('costs')->where('dealer_id', 11)->where('category_key', 'overhead')
            ->update(['category' => 'Transactions', 'category_key' => 'transactions']);
        DB::table('costs')->where('category', 'Transactions')->update(['category_key' => 'transactions']);
        DB::table('vat_types')->where('dealer_id', 11)->where('type', 'overheads')->update(['type' => 'transactions']);
        DB::table('vat_types')->select(['id', 'dealer_id', 'cost_categories'])->orderBy('id')
            ->chunkById(500, function ($rates): void {
                foreach ($rates as $rate) {
                    $categories = json_decode((string) $rate->cost_categories, true);
                    if (! is_array($categories)) {
                        continue;
                    }
                    $normalized = array_values(array_unique(array_map(
                        fn ($category) => $category === 'Transactions' || ((int) $rate->dealer_id === 11 && in_array($category, ['Overheads', 'overhead'], true))
                            ? 'transactions' : $category,
                        $categories,
                    )));
                    if ($normalized !== $categories) {
                        DB::table('vat_types')->where('id', $rate->id)->update(['cost_categories' => json_encode($normalized, JSON_THROW_ON_ERROR)]);
                    }
                }
            });
        DB::table('reports')->where('dealer_id', 11)->select(['id', 'rules'])->orderBy('id')
            ->chunkById(500, function ($reports): void {
                foreach ($reports as $report) {
                    $rules = json_decode((string) $report->rules, true);
                    if (! is_array($rules)) {
                        continue;
                    }
                    $normalized = $rules;
                    foreach ($normalized as &$rule) {
                        if (! is_array($rule) || strcasecmp((string) ($rule['field'] ?? $rule['title'] ?? ''), 'Department') !== 0) {
                            continue;
                        }
                        if (is_array($rule['value'] ?? null)) {
                            array_walk_recursive($rule['value'], function (&$value): void {
                                if ($value === 'overheads') {
                                    $value = 'transactions';
                                }
                            });
                        } elseif (($rule['value'] ?? null) === 'overheads') {
                            $rule['value'] = 'transactions';
                        }
                    }
                    unset($rule);
                    if ($normalized !== $rules) {
                        DB::table('reports')->where('id', $report->id)->update(['rules' => json_encode($normalized, JSON_THROW_ON_ERROR)]);
                    }
                }
            });
    }

    public function down(): void {}
};
