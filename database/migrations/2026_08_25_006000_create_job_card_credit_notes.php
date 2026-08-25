<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_card_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('job_card_id');
            $table->foreignId('financial_document_id')->nullable();
            $table->unsignedBigInteger('number');
            $table->date('document_date');
            $table->string('reason', 1000);
            $table->decimal('net_total', 14, 2);
            $table->decimal('vat_total', 14, 2);
            $table->decimal('gross_total', 14, 2);
            $table->timestamp('posted_at');
            $table->integer('posted_by_user_id');
            $table->timestamps();

            $table->unique('financial_document_id');
            $table->unique(['dealer_id', 'number']);
            $table->index(['job_card_id', 'document_date']);
            $table->foreign('dealer_id')->references('id')->on('dealers')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('job_card_id')->references('id')->on('job_cards')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('financial_document_id')->references('id')->on('financial_documents')->nullOnDelete();
            $table->foreign('posted_by_user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('job_card_credit_note_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_credit_note_id');
            $table->integer('job_card_line_id');
            $table->decimal('quantity', 12, 3);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->boolean('return_to_stock')->default(false);
            $table->foreignId('inventory_movement_id')->nullable();
            $table->timestamps();

            $table->unique(['job_card_credit_note_id', 'job_card_line_id'], 'job_card_credit_lines_source_unique');
            $table->unique('inventory_movement_id', 'job_card_credit_lines_movement_unique');
            $table->foreign('job_card_credit_note_id', 'job_card_credit_lines_note_foreign')
                ->references('id')->on('job_card_credit_notes')->cascadeOnDelete();
            $table->foreign('job_card_line_id', 'job_card_credit_lines_job_line_foreign')
                ->references('id')->on('job_cards_lines')->restrictOnDelete();
            $table->foreign('inventory_movement_id', 'job_card_credit_lines_movement_foreign')
                ->references('id')->on('part_inventory_movements')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_card_credit_note_lines');
        Schema::dropIfExists('job_card_credit_notes');
    }
};
