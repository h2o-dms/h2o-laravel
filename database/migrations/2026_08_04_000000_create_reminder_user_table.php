<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reminder_user')) {
            Schema::create('reminder_user', function (Blueprint $table): void {
                $table->integer('reminder_id');
                $table->integer('user_id');
                $table->primary(['reminder_id', 'user_id']);
            });
        }

        if (Schema::hasTable('reminders') && Schema::hasColumn('reminders', 'for_user_id')) {
            $assignments = DB::table('reminders')
                ->join('users', 'users.id', '=', 'reminders.for_user_id')
                ->where('reminders.for_user_id', '>', 0)
                ->selectRaw('reminders.id AS reminder_id, reminders.for_user_id AS user_id')
                ->get()
                ->map(static fn (object $assignment): array => [
                    'reminder_id' => $assignment->reminder_id,
                    'user_id' => $assignment->user_id,
                ])
                ->all();

            if ($assignments !== []) {
                DB::table('reminder_user')->insertOrIgnore($assignments);
            }

            if ($this->hasForeignKey('reminders', 'reminders_for_user_id_foreign')) {
                Schema::table('reminders', function (Blueprint $table): void {
                    $table->dropForeign('reminders_for_user_id_foreign');
                });
            }

            Schema::table('reminders', function (Blueprint $table): void {
                $table->dropColumn('for_user_id');
            });
        }

        $legacyDealerStatusIndex = $this->indexName('reminders', 'reminders_dealerId_forUserId_status_IDX');
        $dealerStatusIndex = $this->indexName('reminders', 'reminders_dealer_status_index');

        if ($legacyDealerStatusIndex !== null) {
            Schema::table('reminders', function (Blueprint $table) use ($legacyDealerStatusIndex): void {
                $table->dropIndex($legacyDealerStatusIndex);
            });
        }

        if ($dealerStatusIndex === null) {
            Schema::table('reminders', function (Blueprint $table): void {
                $table->index(['dealer_id', 'status'], 'reminders_dealer_status_index');
            });
        }

        if (! Schema::hasIndex('reminder_user', 'reminder_user_user_id_index')) {
            Schema::table('reminder_user', function (Blueprint $table): void {
                $table->index('user_id', 'reminder_user_user_id_index');
            });
        }

        Schema::table('reminder_user', function (Blueprint $table): void {
            if (! $this->hasForeignKey('reminder_user', 'reminder_user_reminder_id_foreign')) {
                $table->foreign('reminder_id', 'reminder_user_reminder_id_foreign')
                    ->references('id')
                    ->on('reminders')
                    ->cascadeOnUpdate()
                    ->restrictOnDelete();
            }

            if (! $this->hasForeignKey('reminder_user', 'reminder_user_user_id_foreign')) {
                $table->foreign('user_id', 'reminder_user_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnUpdate()
                    ->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('reminders')) {
            return;
        }

        if (! Schema::hasColumn('reminders', 'for_user_id')) {
            Schema::table('reminders', function (Blueprint $table): void {
                $table->integer('for_user_id')->nullable()->after('dealer_id');
            });

            if (Schema::hasTable('reminder_user')) {
                $assignments = DB::table('reminder_user')
                    ->selectRaw('reminder_id, MIN(user_id) AS user_id')
                    ->groupBy('reminder_id')
                    ->get();

                foreach ($assignments as $assignment) {
                    DB::table('reminders')
                        ->where('id', $assignment->reminder_id)
                        ->update(['for_user_id' => $assignment->user_id]);
                }
            }
        }

        $dealerStatusIndex = $this->indexName('reminders', 'reminders_dealer_status_index');

        if ($dealerStatusIndex !== null) {
            Schema::table('reminders', function (Blueprint $table) use ($dealerStatusIndex): void {
                $table->dropIndex($dealerStatusIndex);
            });
        }

        if ($this->indexName('reminders', 'reminders_dealerId_forUserId_status_IDX') === null) {
            Schema::table('reminders', function (Blueprint $table): void {
                $table->index(
                    ['dealer_id', 'for_user_id', 'status'],
                    'reminders_dealerId_forUserId_status_IDX',
                );
            });
        }

        if (! $this->hasForeignKey('reminders', 'reminders_for_user_id_foreign')) {
            Schema::table('reminders', function (Blueprint $table): void {
                $table->foreign('for_user_id', 'reminders_for_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnUpdate()
                    ->restrictOnDelete();
            });
        }

        Schema::dropIfExists('reminder_user');
    }

    private function hasForeignKey(string $table, string $name): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        return collect(Schema::getForeignKeys($table))
            ->contains(static fn (array $foreignKey): bool => ($foreignKey['name'] ?? null) === $name);
    }

    private function indexName(string $table, string $name): ?string
    {
        if (! Schema::hasTable($table)) {
            return null;
        }

        $index = collect(Schema::getIndexes($table))
            ->first(static fn (array $index): bool => strcasecmp((string) ($index['name'] ?? ''), $name) === 0);

        return is_array($index) ? (string) $index['name'] : null;
    }
};
