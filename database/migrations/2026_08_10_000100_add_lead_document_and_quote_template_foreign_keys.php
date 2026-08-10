<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
