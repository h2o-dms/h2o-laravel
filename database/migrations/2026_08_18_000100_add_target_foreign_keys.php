<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addForeignKey('targets', 'dealer_id', 'dealers');
        $this->addForeignKey('targets', 'field_id', 'target_fields');
        $this->addForeignKey('targets', 'user_id', 'users');
    }

    public function down(): void
    {
        $this->dropForeignKey('targets', 'user_id');
        $this->dropForeignKey('targets', 'field_id');
        $this->dropForeignKey('targets', 'dealer_id');
    }

    private function addForeignKey(string $table, string $column, string $references): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasTable($references) || $this->hasForeignKey($table, $column)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $references): void {
            $foreignKey = $blueprint->foreign($column)
                ->references('id')
                ->on($references)
                ->restrictOnDelete();

            if ($column === 'user_id') {
                $foreignKey->restrictOnUpdate();
            } else {
                $foreignKey->cascadeOnUpdate();
            }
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
