<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->normalizeQuoteNumbers();

        if (Schema::hasTable('quotes') && ! Schema::hasIndex('quotes', 'quotes_dealer_number_version_unique')) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->unique(
                    ['dealer_id', 'number', 'version'],
                    'quotes_dealer_number_version_unique',
                );
            });
        }

        $this->addForeignKey('lead_documents', 'lead_id', 'leads');
        $this->addForeignKey('lead_documents', 'dealer_id', 'dealers');
        $this->addForeignKey('lead_documents', 'created_by_id', 'users');
        $this->addForeignKey('quote_templates', 'dealer_id', 'dealers');
        $this->addForeignKey('quotes', 'apr_id', 'aprs');
    }

    public function down(): void
    {
        $this->dropForeignKey('quotes', 'apr_id');
        $this->dropForeignKey('quote_templates', 'dealer_id');
        $this->dropForeignKey('lead_documents', 'created_by_id');
        $this->dropForeignKey('lead_documents', 'dealer_id');
        $this->dropForeignKey('lead_documents', 'lead_id');

        if (Schema::hasTable('quotes') && Schema::hasIndex('quotes', 'quotes_dealer_number_version_unique')) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->dropUnique('quotes_dealer_number_version_unique');
            });
        }
    }

    private function normalizeQuoteNumbers(): void
    {
        if (! Schema::hasTable('quotes')
            || ! Schema::hasColumn('quotes', 'number')
            || ! Schema::hasColumn('quotes', 'version')) {
            return;
        }

        $dealerIds = DB::table('quotes')
            ->distinct()
            ->orderBy('dealer_id')
            ->pluck('dealer_id');

        foreach ($dealerIds as $dealerId) {
            $quotes = DB::table('quotes')
                ->where('dealer_id', $dealerId)
                ->orderBy('id')
                ->get(['id', 'number', 'version']);
            $nextNumber = max(0, (int) $quotes->max('number'));
            $usedDimensions = [];

            foreach ($quotes as $quote) {
                $number = (int) $quote->number;
                $version = max(1, (int) $quote->version);
                $dimension = $number.'.'.$version;

                if ($number <= 0 || isset($usedDimensions[$dimension])) {
                    $number = ++$nextNumber;
                    $dimension = $number.'.'.$version;
                }

                $usedDimensions[$dimension] = true;

                if ($number !== (int) $quote->number || $version !== (int) $quote->version) {
                    DB::table('quotes')
                        ->where('id', $quote->id)
                        ->update([
                            'number' => $number,
                            'version' => $version,
                        ]);
                }
            }
        }
    }

    private function addForeignKey(string $table, string $column, string $references): void
    {
        if (! Schema::hasTable($table) || $this->hasForeignKey($table, $column)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $references): void {
            $blueprint->foreign($column)
                ->references('id')
                ->on($references)
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });
    }

    private function dropForeignKey(string $table, string $column): void
    {
        if (! Schema::hasTable($table) || ! $this->hasForeignKey($table, $column)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column): void {
            $blueprint->dropForeign([$column]);
        });
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (($foreignKey['columns'] ?? []) === [$column]) {
                return true;
            }
        }

        return false;
    }
};
