<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $legacyIndex = $this->indexName('reminders_dealerId_forUserId_status_IDX');
        $currentIndex = $this->indexName('reminders_dealer_status_index');

        if ($legacyIndex !== null) {
            Schema::table('reminders', function (Blueprint $table) use ($legacyIndex): void {
                $table->dropIndex($legacyIndex);
            });
        }

        if ($currentIndex === null) {
            Schema::table('reminders', function (Blueprint $table): void {
                $table->index(['dealer_id', 'status'], 'reminders_dealer_status_index');
            });
        }
    }

    public function down(): void
    {
        $index = $this->indexName('reminders_dealer_status_index');
        $legacyIndex = $this->indexName('reminders_dealerId_forUserId_status_IDX');

        if ($index !== null) {
            Schema::table('reminders', function (Blueprint $table) use ($index): void {
                $table->dropIndex($index);
            });
        }

        if ($legacyIndex === null) {
            Schema::table('reminders', function (Blueprint $table): void {
                $table->index(['dealer_id', 'status'], 'reminders_dealerId_forUserId_status_IDX');
            });
        }
    }

    private function indexName(string $name): ?string
    {
        if (! Schema::hasTable('reminders')) {
            return null;
        }

        $index = collect(Schema::getIndexes('reminders'))
            ->first(static fn (array $index): bool => strcasecmp((string) ($index['name'] ?? ''), $name) === 0);

        return is_array($index) ? (string) $index['name'] : null;
    }
};
