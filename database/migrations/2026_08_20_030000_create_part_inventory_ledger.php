<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table): void {
            $table->timestamp('created_at')->nullable()->after('last_supplier_id');
            $table->timestamp('updated_at')->nullable()->after('created_at');

            $table->index(['dealer_id', 'status', 'code'], 'parts_dealer_status_code_index');
            $table->index(['dealer_id', 'status', 'stock'], 'parts_dealer_status_stock_index');
        });

        Schema::table('parts_extras', function (Blueprint $table): void {
            $table->timestamp('created_at')->nullable()->after('xero_c_code');
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });

        DB::table('parts')->where('status', 'inactive')->update(['status' => 'archived']);

        Schema::create('part_inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('part_id');
            $table->string('movement_type', 35);
            $table->decimal('quantity', 12, 3);
            $table->decimal('balance_after', 12, 3);
            $table->decimal('unit_cost_net', 14, 2)->nullable();
            $table->decimal('unit_cost_vat_rate', 5, 2)->nullable();
            $table->decimal('unit_cost_vat', 14, 2)->nullable();
            $table->decimal('unit_cost_gross', 14, 2)->nullable();
            $table->string('source_type', 50)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->string('idempotency_key', 150);
            $table->timestamp('occurred_at');
            $table->integer('posted_by_user_id')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->foreign('dealer_id', 'part_inventory_movements_dealer_id_foreign')
                ->references('id')->on('dealers')->cascadeOnDelete();
            $table->foreign('part_id', 'part_inventory_movements_part_id_foreign')
                ->references('id')->on('parts')->cascadeOnDelete();
            $table->foreign('posted_by_user_id', 'part_inventory_movements_posted_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();

            $table->unique(
                ['dealer_id', 'idempotency_key'],
                'part_inventory_movements_dealer_idempotency_unique',
            );
            $table->index(
                ['dealer_id', 'part_id', 'occurred_at'],
                'part_inventory_movements_dealer_part_date_index',
            );
            $table->index(
                ['source_type', 'source_id', 'source_line_id'],
                'part_inventory_movements_source_index',
            );
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement(<<<'SQL'
INSERT INTO part_inventory_movements (
    dealer_id,
    part_id,
    movement_type,
    quantity,
    balance_after,
    unit_cost_net,
    unit_cost_vat_rate,
    unit_cost_vat,
    unit_cost_gross,
    source_type,
    source_id,
    idempotency_key,
    occurred_at,
    notes,
    created_at,
    updated_at
)
SELECT
    p.dealer_id,
    p.id,
    'opening_balance',
    p.stock,
    p.stock,
    pe.cost_price,
    0,
    0,
    pe.cost_price,
    'legacy_import',
    p.id,
    CONCAT('legacy-opening:', p.id),
    COALESCE(p.last_bought, CURRENT_TIMESTAMP),
    'Opening balance imported from the legacy stock projection.',
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP
FROM parts p
LEFT JOIN parts_extras pe ON pe.id = p.id
WHERE p.stock <> 0
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('part_inventory_movements');

        DB::table('parts')->where('status', 'archived')->update(['status' => 'inactive']);

        Schema::table('parts_extras', function (Blueprint $table): void {
            $table->dropColumn(['created_at', 'updated_at']);
        });

        Schema::table('parts', function (Blueprint $table): void {
            $table->dropIndex('parts_dealer_status_code_index');
            $table->dropIndex('parts_dealer_status_stock_index');
            $table->dropColumn(['created_at', 'updated_at']);
        });
    }
};
