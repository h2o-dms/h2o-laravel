<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('costs', function (Blueprint $table): void {
            $table->integer('vat_type_id')->nullable()->after('vat_rate');
        });
        Schema::table('parts_extras', function (Blueprint $table): void {
            $table->integer('retail_vat_type_id')->nullable()->after('service_vat');
            $table->integer('service_vat_type_id')->nullable()->after('retail_vat_type_id');
        });
        Schema::table('parts_purchases_lines', function (Blueprint $table): void {
            $table->integer('vat_type_id')->nullable()->after('vat_rate');
        });
        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->integer('vat_type_id')->nullable()->after('vat_rate');
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->integer('vat_type_id')->nullable()->after('vat');
        });
        Schema::table('quotes_lines', function (Blueprint $table): void {
            $table->integer('vat_type_id')->nullable()->after('vat_rate');
        });

        $this->normalizeCostCategories();
        $this->invertLegacyReplacementLinks();
        $this->backfillVatRates();
        $this->backfillVatReferences();
        $this->addForeignKeys();
        $this->dropLegacyColumns();
    }

    public function down(): void
    {
        $this->restoreLegacyColumns();
        $this->restoreLegacyValues();
        $this->dropForeignKeys();

        Schema::table('costs', fn (Blueprint $table) => $table->dropColumn('vat_type_id'));
        Schema::table('parts_extras', fn (Blueprint $table) => $table->dropColumn([
            'retail_vat_type_id',
            'service_vat_type_id',
        ]));
        Schema::table('parts_purchases_lines', fn (Blueprint $table) => $table->dropColumn('vat_type_id'));
        Schema::table('parts_sales_lines', fn (Blueprint $table) => $table->dropColumn('vat_type_id'));
        Schema::table('job_cards_lines', fn (Blueprint $table) => $table->dropColumn('vat_type_id'));
        Schema::table('quotes_lines', fn (Blueprint $table) => $table->dropColumn('vat_type_id'));
    }

    private function normalizeCostCategories(): void
    {
        $aliases = [
            'administration' => 'administration',
            'other' => 'other',
            'overheads' => 'overhead',
            'overhead' => 'overhead',
            'transactions' => 'transactions',
            'quote add ons' => 'quote_add_on',
            'quote add-ons' => 'quote_add_on',
            'quote_add_on' => 'quote_add_on',
            'reconditioning' => 'reconditioning',
            'service aftersales' => 'service_aftersales',
            'service_aftersales' => 'service_aftersales',
            'taxes & charges' => 'taxes_and_charges',
            'taxes_and_charges' => 'taxes_and_charges',
            'warranty' => 'warranty',
        ];

        DB::table('vat_types')
            ->select(['id', 'cost_categories'])
            ->orderBy('id')
            ->chunkById(500, function ($rates) use ($aliases): void {
                foreach ($rates as $rate) {
                    $decoded = json_decode((string) ($rate->cost_categories ?? ''), true);
                    $categories = is_array($decoded) ? array_values($decoded) : [];
                    $normalized = [];

                    foreach ($categories as $category) {
                        $value = trim((string) $category);
                        $key = $aliases[mb_strtolower($value)] ?? $value;

                        if ($key !== '' && ! in_array($key, $normalized, true)) {
                            $normalized[] = $key;
                        }
                    }

                    DB::table('vat_types')->where('id', $rate->id)->update([
                        'cost_categories' => json_encode($normalized, JSON_UNESCAPED_SLASHES),
                    ]);
                }
            });
    }

    private function invertLegacyReplacementLinks(): void
    {
        DB::statement(<<<'SQL'
UPDATE vat_types replacement
JOIN vat_types original
  ON original.legacy_replaced_by_id = replacement.id
 AND original.dealer_id = replacement.dealer_id
SET replacement.replacement_of_id = original.id
WHERE original.legacy_replaced_by_id IS NOT NULL
  AND original.legacy_replaced_by_id > 0
  AND replacement.replacement_of_id IS NULL
SQL);
    }

    private function backfillVatRates(): void
    {
        DB::statement('UPDATE parts_purchases_lines SET vat_rate = legacy_vat_rate_percent WHERE legacy_vat_rate_percent IS NOT NULL');
        DB::statement('UPDATE parts_sales_lines SET vat_rate = legacy_vat_rate_percent WHERE legacy_vat_rate_percent IS NOT NULL');
    }

    private function backfillVatReferences(): void
    {
        DB::statement(<<<'SQL'
UPDATE costs child
JOIN vat_types vat ON vat.id = child.legacy_vat_type_id AND vat.dealer_id = child.dealer_id
SET child.vat_type_id = vat.id
WHERE child.legacy_vat_type_id IS NOT NULL AND child.legacy_vat_type_id > 0
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_extras child
JOIN parts parent ON parent.id = child.id
JOIN vat_types vat ON vat.id = child.legacy_retail_vat_type_id AND vat.dealer_id = parent.dealer_id
SET child.retail_vat_type_id = vat.id
WHERE child.legacy_retail_vat_type_id IS NOT NULL AND child.legacy_retail_vat_type_id > 0
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_extras child
JOIN parts parent ON parent.id = child.id
JOIN vat_types vat ON vat.id = child.legacy_service_vat_type_id AND vat.dealer_id = parent.dealer_id
SET child.service_vat_type_id = vat.id
WHERE child.legacy_service_vat_type_id IS NOT NULL AND child.legacy_service_vat_type_id > 0
SQL);

        $this->backfillLineReference('parts_purchases_lines', 'purchase_id', 'parts_purchases');
        $this->backfillLineReference('parts_sales_lines', 'part_sale_id', 'parts_sales');
        $this->backfillLineReference('job_cards_lines', 'job_card_id', 'job_cards');
        $this->backfillLineReference('overheads_transactions_lines', 'transaction_id', 'overheads_transactions');
        $this->backfillLineReference('quotes_lines', 'quote_id', 'quotes');
    }

    private function backfillLineReference(string $lineTable, string $parentColumn, string $parentTable): void
    {
        DB::statement(sprintf(
            'UPDATE `%s` child
             JOIN `%s` parent ON parent.id = child.`%s`
             JOIN vat_types vat ON vat.id = child.legacy_vat_type_id AND vat.dealer_id = parent.dealer_id
             SET child.vat_type_id = vat.id
             WHERE child.legacy_vat_type_id IS NOT NULL AND child.legacy_vat_type_id > 0',
            $lineTable,
            $parentTable,
            $parentColumn,
        ));
    }

    private function addForeignKeys(): void
    {
        $this->addForeignKey('costs', 'vat_type_id', 'costs_vat_type_index', 'costs_vat_type_foreign');
        $this->addForeignKey('parts_extras', 'retail_vat_type_id', 'parts_extras_retail_vat_type_index', 'parts_extras_retail_vat_type_foreign');
        $this->addForeignKey('parts_extras', 'service_vat_type_id', 'parts_extras_service_vat_type_index', 'parts_extras_service_vat_type_foreign');
        $this->addForeignKey('parts_purchases_lines', 'vat_type_id', 'parts_purchase_lines_vat_type_index', 'parts_purchase_lines_vat_type_foreign');
        $this->addForeignKey('parts_sales_lines', 'vat_type_id', 'parts_sale_lines_vat_type_index', 'parts_sale_lines_vat_type_foreign');
        $this->addForeignKey('job_cards_lines', 'vat_type_id', 'job_card_lines_vat_type_index', 'job_card_lines_vat_type_foreign');
        $this->addForeignKey('quotes_lines', 'vat_type_id', 'quote_lines_vat_type_index', 'quote_lines_vat_type_foreign');
    }

    private function addForeignKey(string $tableName, string $column, string $index, string $foreign): void
    {
        Schema::table($tableName, function (Blueprint $table) use ($column, $index, $foreign): void {
            $table->index($column, $index);
            $table->foreign($column, $foreign)->references('id')->on('vat_types')->nullOnDelete();
        });
    }

    private function dropLegacyColumns(): void
    {
        Schema::table('vat_types', fn (Blueprint $table) => $table->dropColumn('legacy_replaced_by_id'));
        Schema::table('costs', fn (Blueprint $table) => $table->dropColumn('legacy_vat_type_id'));
        Schema::table('parts_extras', fn (Blueprint $table) => $table->dropColumn([
            'legacy_retail_vat_type_id',
            'legacy_service_vat_type_id',
        ]));
        Schema::table('parts_purchases_lines', fn (Blueprint $table) => $table->dropColumn([
            'legacy_vat_type_id',
            'legacy_vat_rate_percent',
        ]));
        Schema::table('parts_sales_lines', fn (Blueprint $table) => $table->dropColumn([
            'legacy_vat_type_id',
            'legacy_vat_rate_percent',
        ]));
        Schema::table('job_cards_lines', fn (Blueprint $table) => $table->dropColumn('legacy_vat_type_id'));
        Schema::table('overheads_transactions_lines', fn (Blueprint $table) => $table->dropColumn('legacy_vat_type_id'));
        Schema::table('quotes_lines', fn (Blueprint $table) => $table->dropColumn('legacy_vat_type_id'));
    }

    private function restoreLegacyColumns(): void
    {
        Schema::table('vat_types', fn (Blueprint $table) => $table->integer('legacy_replaced_by_id')->nullable());
        Schema::table('costs', fn (Blueprint $table) => $table->integer('legacy_vat_type_id')->nullable());
        Schema::table('parts_extras', function (Blueprint $table): void {
            $table->integer('legacy_retail_vat_type_id')->nullable();
            $table->integer('legacy_service_vat_type_id')->nullable();
        });
        Schema::table('parts_purchases_lines', function (Blueprint $table): void {
            $table->integer('legacy_vat_type_id')->nullable();
            $table->decimal('legacy_vat_rate_percent', 5, 2)->nullable();
        });
        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->integer('legacy_vat_type_id')->nullable();
            $table->decimal('legacy_vat_rate_percent', 5, 2)->nullable();
        });
        Schema::table('job_cards_lines', fn (Blueprint $table) => $table->integer('legacy_vat_type_id')->nullable());
        Schema::table('overheads_transactions_lines', fn (Blueprint $table) => $table->integer('legacy_vat_type_id')->nullable());
        Schema::table('quotes_lines', fn (Blueprint $table) => $table->integer('legacy_vat_type_id')->nullable());
    }

    private function restoreLegacyValues(): void
    {
        DB::statement('UPDATE costs SET legacy_vat_type_id = vat_type_id');
        DB::statement('UPDATE parts_extras SET legacy_retail_vat_type_id = retail_vat_type_id, legacy_service_vat_type_id = service_vat_type_id');
        DB::statement('UPDATE parts_purchases_lines SET legacy_vat_type_id = vat_type_id, legacy_vat_rate_percent = vat_rate');
        DB::statement('UPDATE parts_sales_lines SET legacy_vat_type_id = vat_type_id, legacy_vat_rate_percent = vat_rate');
        DB::statement('UPDATE job_cards_lines SET legacy_vat_type_id = vat_type_id');
        DB::statement('UPDATE overheads_transactions_lines SET legacy_vat_type_id = vat_type_id');
        DB::statement('UPDATE quotes_lines SET legacy_vat_type_id = vat_type_id');
        DB::statement(<<<'SQL'
UPDATE vat_types original
JOIN vat_types replacement ON replacement.replacement_of_id = original.id
SET original.legacy_replaced_by_id = replacement.id
SQL);
    }

    private function dropForeignKeys(): void
    {
        $this->dropForeignKey('costs', 'costs_vat_type_index', 'costs_vat_type_foreign');
        $this->dropForeignKey('parts_extras', 'parts_extras_retail_vat_type_index', 'parts_extras_retail_vat_type_foreign');
        $this->dropForeignKey('parts_extras', 'parts_extras_service_vat_type_index', 'parts_extras_service_vat_type_foreign');
        $this->dropForeignKey('parts_purchases_lines', 'parts_purchase_lines_vat_type_index', 'parts_purchase_lines_vat_type_foreign');
        $this->dropForeignKey('parts_sales_lines', 'parts_sale_lines_vat_type_index', 'parts_sale_lines_vat_type_foreign');
        $this->dropForeignKey('job_cards_lines', 'job_card_lines_vat_type_index', 'job_card_lines_vat_type_foreign');
        $this->dropForeignKey('quotes_lines', 'quote_lines_vat_type_index', 'quote_lines_vat_type_foreign');
    }

    private function dropForeignKey(string $tableName, string $index, string $foreign): void
    {
        Schema::table($tableName, function (Blueprint $table) use ($index, $foreign): void {
            $table->dropForeign($foreign);
            $table->dropIndex($index);
        });
    }
};
