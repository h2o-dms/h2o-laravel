<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('vehicle_extras', 'images')) {
            Schema::table('vehicle_extras', function (Blueprint $table): void {
                $table->longText('images')->nullable()->after('image');
            });
        }

        if (! Schema::hasColumn('vat_types', 'legacy_replaced_by_id')) {
            Schema::table('vat_types', function (Blueprint $table): void {
                $table->integer('legacy_replaced_by_id')->nullable()->after('include_in_tax_report');
            });
        }

        if (! Schema::hasColumn('vat_types', 'cost_categories')) {
            Schema::table('vat_types', function (Blueprint $table): void {
                $table->longText('cost_categories')->nullable()->after('parts_type');
            });
        }

        if (! Schema::hasColumn('vat_types', 'applies_to_vehicles')) {
            Schema::table('vat_types', function (Blueprint $table): void {
                $table->boolean('applies_to_vehicles')->default(false)->after('cost_categories');
            });
        }

        $this->addLegacyInteger('costs', 'legacy_vat_type_id', 'vat_rate');
        $this->addLegacyInteger('parts_extras', 'legacy_retail_vat_type_id', 'service_vat');
        $this->addLegacyInteger('parts_extras', 'legacy_service_vat_type_id', 'legacy_retail_vat_type_id');
        $this->addLegacyInteger('parts_purchases_lines', 'legacy_vat_type_id', ['vat', 'vat_rate']);
        $this->addLegacyDecimal('parts_purchases_lines', 'legacy_vat_rate_percent', 'legacy_vat_type_id');
        $this->addLegacyInteger('parts_sales_lines', 'legacy_vat_type_id', ['vat', 'vat_rate']);
        $this->addLegacyDecimal('parts_sales_lines', 'legacy_vat_rate_percent', 'legacy_vat_type_id');
        $this->addLegacyInteger('job_cards_lines', 'legacy_vat_type_id', 'vat');
        $this->addLegacyInteger('overheads_transactions_lines', 'legacy_vat_type_id', 'vat_rate');
        $this->addLegacyInteger('quotes_lines', 'legacy_vat_type_id', 'vat');
    }

    public function down(): void
    {
        $this->dropColumns('vehicle_extras', ['images']);
        $this->dropColumns('vat_types', [
            'legacy_replaced_by_id',
            'cost_categories',
            'applies_to_vehicles',
        ]);
        $this->dropColumns('costs', ['legacy_vat_type_id']);
        $this->dropColumns('parts_extras', [
            'legacy_retail_vat_type_id',
            'legacy_service_vat_type_id',
        ]);
        $this->dropColumns('parts_purchases_lines', [
            'legacy_vat_type_id',
            'legacy_vat_rate_percent',
        ]);
        $this->dropColumns('parts_sales_lines', [
            'legacy_vat_type_id',
            'legacy_vat_rate_percent',
        ]);
        $this->dropColumns('job_cards_lines', ['legacy_vat_type_id']);
        $this->dropColumns('overheads_transactions_lines', ['legacy_vat_type_id']);
        $this->dropColumns('quotes_lines', ['legacy_vat_type_id']);
    }

    /** @param string|array<int, string> $after */
    private function addLegacyInteger(string $tableName, string $column, string|array $after): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, $column)) {
            return;
        }

        $afterColumn = $this->firstExistingColumn($tableName, $after);

        Schema::table($tableName, function (Blueprint $table) use ($column, $afterColumn): void {
            $definition = $table->integer($column)->nullable();

            if ($afterColumn !== null) {
                $definition->after($afterColumn);
            }
        });
    }

    /** @param string|array<int, string> $after */
    private function addLegacyDecimal(string $tableName, string $column, string|array $after): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, $column)) {
            return;
        }

        $afterColumn = $this->firstExistingColumn($tableName, $after);

        Schema::table($tableName, function (Blueprint $table) use ($column, $afterColumn): void {
            $definition = $table->decimal($column, 5, 2)->nullable();

            if ($afterColumn !== null) {
                $definition->after($afterColumn);
            }
        });
    }

    /** @param string|array<int, string> $columns */
    private function firstExistingColumn(string $tableName, string|array $columns): ?string
    {
        foreach ((array) $columns as $column) {
            if (Schema::hasColumn($tableName, $column)) {
                return $column;
            }
        }

        return null;
    }

    /** @param array<int, string> $columns */
    private function dropColumns(string $tableName, array $columns): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        $existing = array_values(array_filter(
            $columns,
            fn (string $column): bool => Schema::hasColumn($tableName, $column),
        ));

        if ($existing !== []) {
            Schema::table($tableName, function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }
};
