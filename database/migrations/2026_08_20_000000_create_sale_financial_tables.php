<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_charges', function (Blueprint $table): void {
            $table->id();
            $table->integer('sale_id');
            $table->integer('dealer_id');
            $table->integer('vat_type_id')->nullable();
            $table->string('description');
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 35)->default('active');
            $table->timestamps();

            $table->foreign('sale_id', 'sale_charges_sale_id_foreign')
                ->references('id')
                ->on('sales')
                ->cascadeOnDelete();
            $table->foreign('dealer_id', 'sale_charges_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnDelete();
            $table->foreign('vat_type_id', 'sale_charges_vat_type_id_foreign')
                ->references('id')
                ->on('vat_types')
                ->nullOnDelete();

            $table->index(['sale_id', 'status', 'sort_order'], 'sale_charges_sale_status_order_index');
            $table->index(['dealer_id', 'status'], 'sale_charges_dealer_status_index');
        });

        Schema::create('sale_financials', function (Blueprint $table): void {
            $table->integer('sale_id')->primary();
            $table->integer('dealer_id');
            $table->integer('vat_type_id')->nullable();
            $table->char('currency', 3)->default('EUR');
            $table->char('jurisdiction', 2)->default('IE');
            $table->string('vat_scheme', 20);
            $table->decimal('sale_vat_rate', 5, 2);
            $table->decimal('margin_vat_rate', 5, 2);

            foreach ([
                'vehicle_retail_gross',
                'sale_charges_net',
                'sale_charges_vat',
                'sale_charges_gross',
                'invoice_net',
                'invoice_vat',
                'invoice_gross',
                'purchase_net',
                'purchase_vat',
                'purchase_gross',
                'taxes_and_charges_net',
                'taxes_and_charges_vat',
                'taxes_and_charges_gross',
                'warranty_cost_net',
                'warranty_cost_vat',
                'warranty_cost_gross',
                'administration_cost_net',
                'administration_cost_vat',
                'administration_cost_gross',
                'reconditioning_cost_net',
                'reconditioning_cost_vat',
                'reconditioning_cost_gross',
                'aftersales_cost_net',
                'aftersales_cost_vat',
                'aftersales_cost_gross',
                'parts_cost_net',
                'parts_cost_vat',
                'parts_cost_gross',
                'other_cost_net',
                'other_cost_vat',
                'other_cost_gross',
                'total_cost_net',
                'total_cost_vat',
                'total_cost_gross',
                'taxable_vehicle_gross',
                'taxable_margin',
                'vehicle_output_vat',
                'margin_vat',
                'accounting_gross_profit',
                'accounting_net_profit',
                'actual_net_profit',
                'finance_subsidy',
                'profit_including_finance_subsidy',
            ] as $column) {
                $table->decimal($column, 14, 2)->default(0);
            }

            $table->unsignedSmallInteger('calculation_version');
            $table->char('input_hash', 64);
            $table->timestamp('calculated_at');
            $table->timestamp('invoice_locked_at')->nullable();
            $table->timestamps();

            $table->foreign('sale_id', 'sale_financials_sale_id_foreign')
                ->references('id')
                ->on('sales')
                ->cascadeOnDelete();
            $table->foreign('dealer_id', 'sale_financials_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnDelete();
            $table->foreign('vat_type_id', 'sale_financials_vat_type_id_foreign')
                ->references('id')
                ->on('vat_types')
                ->nullOnDelete();

            $table->index(['dealer_id', 'actual_net_profit'], 'sale_financials_dealer_profit_index');
            $table->index(['dealer_id', 'calculated_at'], 'sale_financials_dealer_calculated_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_financials');
        Schema::dropIfExists('sale_charges');
    }
};
