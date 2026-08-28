<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_sale_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('sale_id');
            $table->foreignId('financial_document_id')->nullable();
            $table->unsignedBigInteger('number');
            $table->date('document_date');
            $table->string('reason', 1000);
            $table->decimal('net_total', 14, 2);
            $table->decimal('vat_total', 14, 2);
            $table->decimal('gross_total', 14, 2);
            $table->boolean('is_full_credit')->default(false);
            $table->timestamp('posted_at');
            $table->integer('posted_by_user_id');
            $table->timestamps();

            $table->unique('financial_document_id', 'vehicle_sale_credits_document_unique');
            $table->unique(['dealer_id', 'number'], 'vehicle_sale_credits_dealer_number_unique');
            $table->index(['sale_id', 'document_date'], 'vehicle_sale_credits_sale_date_index');
            $table->foreign('dealer_id')->references('id')->on('dealers')->restrictOnDelete();
            $table->foreign('sale_id')->references('id')->on('sales')->restrictOnDelete();
            $table->foreign('financial_document_id')->references('id')->on('financial_documents')->nullOnDelete();
            $table->foreign('posted_by_user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('vehicle_sale_credit_note_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_sale_credit_note_id');
            $table->foreignId('financial_document_line_id');
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->timestamps();

            $table->unique(
                ['vehicle_sale_credit_note_id', 'financial_document_line_id'],
                'vehicle_sale_credit_lines_source_unique',
            );
            $table->index('financial_document_line_id', 'vehicle_sale_credit_lines_original_index');
            $table->foreign('vehicle_sale_credit_note_id', 'vehicle_sale_credit_lines_note_foreign')
                ->references('id')->on('vehicle_sale_credit_notes')->cascadeOnDelete();
            $table->foreign('financial_document_line_id', 'vehicle_sale_credit_lines_document_line_foreign')
                ->references('id')->on('financial_document_lines')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_sale_credit_note_lines');
        Schema::dropIfExists('vehicle_sale_credit_notes');
    }
};
