<?php

use App\ListViews\ListViewRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('views', function (Blueprint $table): void {
            $table->renameColumn('created_by', 'legacy_created_by');
            $table->renameColumn('created_date', 'created_at');
            $table->renameColumn('section', 'legacy_section');
            $table->renameColumn('fields', 'legacy_fields');
            $table->renameColumn('share', 'legacy_share');
        });

        Schema::table('views', function (Blueprint $table): void {
            $table->integer('owner_id')->nullable()->after('dealer_id');
            $table->string('listing_key', 50)->nullable()->after('title');
            $table->json('columns')->nullable()->after('listing_key');
            $table->string('visibility', 20)->default('private')->after('columns');
            $table->boolean('is_system')->default(false)->after('visibility');
            $table->boolean('is_default')->default(false)->after('is_system');
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });

        Schema::create('view_user', function (Blueprint $table): void {
            $table->integer('view_id');
            $table->integer('user_id');
            $table->primary(['view_id', 'user_id']);
        });

        Schema::create('user_view_preferences', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id');
            $table->string('listing_key', 50);
            $table->integer('view_id')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'listing_key']);
        });

        $this->normalizeLegacyRows();

        Schema::table('views', function (Blueprint $table): void {
            $table->index(['dealer_id', 'listing_key', 'status'], 'views_dealer_listing_status_index');
            $table->index(['owner_id', 'listing_key'], 'views_owner_listing_index');
            $table->foreign('owner_id', 'views_owner_id_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });

        Schema::table('view_user', function (Blueprint $table): void {
            $table->foreign('view_id', 'view_user_view_id_foreign')
                ->references('id')
                ->on('views')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('user_id', 'view_user_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });

        Schema::table('user_view_preferences', function (Blueprint $table): void {
            $table->foreign('user_id', 'user_view_preferences_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('view_id', 'user_view_preferences_view_id_foreign')
                ->references('id')
                ->on('views')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `views` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            DB::statement('ALTER TABLE `views` MODIFY `listing_key` VARCHAR(50) NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_view_preferences');
        Schema::dropIfExists('view_user');

        Schema::table('views', function (Blueprint $table): void {
            $table->dropForeign('views_owner_id_foreign');
            $table->dropIndex('views_dealer_listing_status_index');
            $table->dropIndex('views_owner_listing_index');
            $table->dropColumn([
                'owner_id',
                'listing_key',
                'columns',
                'visibility',
                'is_system',
                'is_default',
                'updated_at',
            ]);
        });

        Schema::table('views', function (Blueprint $table): void {
            $table->renameColumn('legacy_created_by', 'created_by');
            $table->renameColumn('created_at', 'created_date');
            $table->renameColumn('legacy_section', 'section');
            $table->renameColumn('legacy_fields', 'fields');
            $table->renameColumn('legacy_share', 'share');
        });
    }

    private function normalizeLegacyRows(): void
    {
        $registry = app(ListViewRegistry::class);

        DB::table('views')->orderBy('id')->each(function (object $view) use ($registry): void {
            $listingKey = $registry->canonicalKey((string) $view->legacy_section)
                ?? 'legacy.'.Str::slug((string) $view->legacy_section, '_');
            $legacyColumns = $this->decodeArray($view->legacy_fields);
            $sharedLegacyUserIds = $this->decodeArray($view->legacy_share);
            $isSystem = strcasecmp(trim((string) $view->legacy_created_by), 'System') === 0;
            $ownerId = $isSystem
                ? null
                : $this->resolveUserId((string) $view->legacy_created_by, (int) $view->dealer_id);

            DB::table('views')->where('id', $view->id)->update([
                'owner_id' => $ownerId,
                'listing_key' => $listingKey,
                'columns' => json_encode(
                    $registry->exists($listingKey)
                        ? $registry->normalizeColumns($listingKey, $legacyColumns)
                        : [],
                    JSON_THROW_ON_ERROR,
                ),
                'visibility' => $sharedLegacyUserIds !== [] ? 'selected' : 'dealer',
                'is_system' => $isSystem,
                'updated_at' => $view->created_at,
            ]);

            foreach ($sharedLegacyUserIds as $legacyUserId) {
                $sharedUserId = $this->resolveUserId((string) $legacyUserId, (int) $view->dealer_id);

                if ($sharedUserId !== null) {
                    DB::table('view_user')->insertOrIgnore([
                        'view_id' => $view->id,
                        'user_id' => $sharedUserId,
                    ]);
                }
            }
        });

        DB::table('views')
            ->where('is_system', true)
            ->select(['dealer_id', 'listing_key'])
            ->distinct()
            ->get()
            ->each(function (object $group): void {
                $candidates = DB::table('views')
                    ->where('dealer_id', $group->dealer_id)
                    ->where('listing_key', $group->listing_key)
                    ->where('is_system', true)
                    ->orderBy('id')
                    ->get(['id', 'title']);

                $default = $candidates->first(
                    static fn (object $view): bool => str_contains(strtolower((string) $view->title), 'standard'),
                ) ?? $candidates->first();

                if ($default !== null) {
                    DB::table('views')->where('id', $default->id)->update(['is_default' => true]);
                }
            });
    }

    /** @return array<int, string|int> */
    private function decodeArray(mixed $value): array
    {
        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function resolveUserId(string $legacyUserId, int $dealerId): ?int
    {
        if (! ctype_digit(trim($legacyUserId)) || (int) $legacyUserId <= 0) {
            return null;
        }

        return DB::table('users')
            ->where('legacy_user_id', (int) $legacyUserId)
            ->where('dealer_id', $dealerId)
            ->value('id');
    }
};
