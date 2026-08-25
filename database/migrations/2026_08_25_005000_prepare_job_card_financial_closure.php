<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('job_cards', 'financial_document_id')) {
            Schema::table('job_cards', function (Blueprint $table): void {
                $table->foreignId('financial_document_id')->nullable()->after('warranty_partner_id');
                $table->timestamp('submitted_for_approval_at')->nullable()->after('financial_document_id');
                $table->timestamp('closed_at')->nullable()->after('submitted_for_approval_at');
                // users.id is a signed INT retained from the legacy database.
                $table->integer('closed_by_user_id')->nullable()->after('closed_at');
                $table->date('closure_document_date')->nullable()->after('closed_by_user_id');
                $table->decimal('closure_net_total', 14, 2)->nullable()->after('closure_document_date');
                $table->decimal('closure_vat_total', 14, 2)->nullable()->after('closure_net_total');
                $table->decimal('closure_gross_total', 14, 2)->nullable()->after('closure_vat_total');
                $table->decimal('closure_parts_cost_net', 14, 2)->nullable()->after('closure_gross_total');
            });
        } else {
            Schema::table('job_cards', function (Blueprint $table): void {
                $table->integer('closed_by_user_id')->nullable()->change();
            });
        }

        Schema::table('job_cards', function (Blueprint $table): void {
            if (! $this->hasIndex('job_cards', 'job_cards_financial_document_unique')) {
                $table->unique('financial_document_id', 'job_cards_financial_document_unique');
            }
            if (! $this->hasIndex('job_cards', 'job_cards_approval_queue_index')) {
                $table->index(['dealer_id', 'status', 'submitted_for_approval_at'], 'job_cards_approval_queue_index');
            }
            if (! $this->hasForeign('job_cards', 'job_cards_financial_document_foreign')) {
                $table->foreign('financial_document_id', 'job_cards_financial_document_foreign')
                    ->references('id')->on('financial_documents')->nullOnDelete();
            }
            if (! $this->hasForeign('job_cards', 'job_cards_closed_by_foreign')) {
                $table->foreign('closed_by_user_id', 'job_cards_closed_by_foreign')
                    ->references('id')->on('users')->restrictOnDelete();
            }
        });

        if (! Schema::hasColumn('job_cards_lines', 'unit_cost_net_snapshot')) {
            Schema::table('job_cards_lines', function (Blueprint $table): void {
                $table->decimal('unit_cost_net_snapshot', 14, 2)->nullable()->after('processed');
                $table->decimal('net_amount_snapshot', 14, 2)->nullable()->after('unit_cost_net_snapshot');
                $table->decimal('vat_amount_snapshot', 14, 2)->nullable()->after('net_amount_snapshot');
                $table->decimal('gross_amount_snapshot', 14, 2)->nullable()->after('vat_amount_snapshot');
                $table->foreignId('inventory_movement_id')->nullable()->after('gross_amount_snapshot');
                // applied_costs.id is a signed INT retained from the legacy database.
                $table->integer('applied_cost_id')->nullable()->after('inventory_movement_id');
            });
        }

        Schema::table('job_cards_lines', function (Blueprint $table): void {
            if (! $this->hasIndex('job_cards_lines', 'job_card_lines_inventory_movement_unique')) {
                $table->unique('inventory_movement_id', 'job_card_lines_inventory_movement_unique');
            }
            if (! $this->hasIndex('job_cards_lines', 'job_card_lines_applied_cost_unique')) {
                $table->unique('applied_cost_id', 'job_card_lines_applied_cost_unique');
            }
            if (! $this->hasForeign('job_cards_lines', 'job_card_lines_inventory_movement_foreign')) {
                $table->foreign('inventory_movement_id', 'job_card_lines_inventory_movement_foreign')
                    ->references('id')->on('part_inventory_movements')->restrictOnDelete();
            }
            if (! $this->hasForeign('job_cards_lines', 'job_card_lines_applied_cost_foreign')) {
                $table->foreign('applied_cost_id', 'job_card_lines_applied_cost_foreign')
                    ->references('id')->on('applied_costs')->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->dropForeign('job_card_lines_inventory_movement_foreign');
            $table->dropForeign('job_card_lines_applied_cost_foreign');
            $table->dropUnique('job_card_lines_inventory_movement_unique');
            $table->dropUnique('job_card_lines_applied_cost_unique');
            $table->dropColumn([
                'unit_cost_net_snapshot', 'net_amount_snapshot', 'vat_amount_snapshot',
                'gross_amount_snapshot', 'inventory_movement_id', 'applied_cost_id',
            ]);
        });

        Schema::table('job_cards', function (Blueprint $table): void {
            $table->dropForeign('job_cards_financial_document_foreign');
            $table->dropForeign('job_cards_closed_by_foreign');
            $table->dropUnique('job_cards_financial_document_unique');
            $table->dropIndex('job_cards_approval_queue_index');
            $table->dropColumn([
                'financial_document_id', 'submitted_for_approval_at', 'closed_at',
                'closed_by_user_id', 'closure_document_date', 'closure_net_total',
                'closure_vat_total', 'closure_gross_total', 'closure_parts_cost_net',
            ]);
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains('name', $name);
    }

    private function hasForeign(string $table, string $name): bool
    {
        return collect(Schema::getForeignKeys($table))->contains('name', $name);
    }
};
