<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_purchase_bills', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('dealer_id')->index();
            $table->unsignedInteger('vehicle_id')->unique();
            $table->unsignedBigInteger('financial_document_id')->nullable();
            $table->string('xero_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_purchase_bills');
    }
};
