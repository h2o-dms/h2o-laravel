<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_supplier_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('vehicle_id');
            $table->foreignId('financial_document_id')->nullable();
            $table->integer('supplier_id');
            $table->integer('vat_type_id');
            $table->unsignedBigInteger('number');
            $table->date('document_date');
            $table->string('supplier_reference')->nullable();
            $table->string('reason', 1000);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('net_total', 14, 2);
            $table->decimal('vat_total', 14, 2);
            $table->decimal('gross_total', 14, 2);
            $table->timestamp('posted_at');
            $table->integer('posted_by_user_id');
            $table->timestamps();

            $table->unique('vehicle_id', 'vehicle_supplier_credits_vehicle_unique');
            $table->unique('financial_document_id', 'vehicle_supplier_credits_document_unique');
            $table->unique(['dealer_id', 'number'], 'vehicle_supplier_credits_dealer_number_unique');
            $table->index(['supplier_id', 'document_date'], 'vehicle_supplier_credits_supplier_date_index');
            $table->foreign('dealer_id')->references('id')->on('dealers')->restrictOnDelete();
            $table->foreign('vehicle_id')->references('id')->on('vehicles')->restrictOnDelete();
            $table->foreign('financial_document_id')->references('id')->on('financial_documents')->nullOnDelete();
            $table->foreign('supplier_id')->references('id')->on('contacts')->restrictOnDelete();
            $table->foreign('vat_type_id')->references('id')->on('vat_types')->restrictOnDelete();
            $table->foreign('posted_by_user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_supplier_credit_notes');
    }
};
