<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applied_costs', function (Blueprint $table): void {
            $table->decimal('gross_amount', 14, 2)->default(0)->after('vat');
            $table->string('cost_name_snapshot')->nullable()->after('description_line');
            $table->string('cost_category_key_snapshot', 35)->default('other')->after('cost_name_snapshot');
            $table->string('cost_category_snapshot')->nullable()->after('cost_category_key_snapshot');
            $table->text('cost_description_snapshot')->nullable()->after('cost_category_snapshot');
            $table->string('xero_code_snapshot')->nullable()->after('cost_description_snapshot');
            $table->integer('created_by_user_id')->nullable()->after('xero_code_snapshot');
            $table->integer('updated_by_user_id')->nullable()->after('created_by_user_id');
            $table->timestamp('reversed_at')->nullable()->after('updated_by_user_id');
            $table->integer('reversed_by_user_id')->nullable()->after('reversed_at');
            $table->string('reversal_reason', 500)->nullable()->after('reversed_by_user_id');
            $table->timestamp('created_at')->nullable()->after('reversal_reason');
            $table->timestamp('updated_at')->nullable()->after('created_at');

            $table->foreign('created_by_user_id', 'applied_costs_created_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by_user_id', 'applied_costs_updated_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('reversed_by_user_id', 'applied_costs_reversed_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();

            $table->index(
                ['dealer_id', 'vehicle_id', 'status', 'date_applied'],
                'applied_costs_dealer_vehicle_status_date_index',
            );
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement(<<<'SQL'
UPDATE applied_costs ac
LEFT JOIN costs c ON c.id = ac.cost_id
SET ac.gross_amount = ROUND(ac.amount + ac.vat, 2),
    ac.cost_name_snapshot = COALESCE(c.name, ac.description_line, 'Legacy cost'),
    ac.cost_category_key_snapshot = COALESCE(c.category_key, 'other'),
    ac.cost_category_snapshot = COALESCE(c.category, 'Other'),
    ac.cost_description_snapshot = c.description,
    ac.xero_code_snapshot = c.xero_code,
    ac.created_at = COALESCE(ac.date_applied, CURRENT_TIMESTAMP),
    ac.updated_at = COALESCE(ac.date_applied, CURRENT_TIMESTAMP)
SQL);
        }
    }

    public function down(): void
    {
        Schema::table('applied_costs', function (Blueprint $table): void {
            $table->dropForeign('applied_costs_created_by_user_id_foreign');
            $table->dropForeign('applied_costs_updated_by_user_id_foreign');
            $table->dropForeign('applied_costs_reversed_by_user_id_foreign');
            $table->dropIndex('applied_costs_dealer_vehicle_status_date_index');
            $table->dropColumn([
                'gross_amount',
                'cost_name_snapshot',
                'cost_category_key_snapshot',
                'cost_category_snapshot',
                'cost_description_snapshot',
                'xero_code_snapshot',
                'created_by_user_id',
                'updated_by_user_id',
                'reversed_at',
                'reversed_by_user_id',
                'reversal_reason',
                'created_at',
                'updated_at',
            ]);
        });
    }
};
