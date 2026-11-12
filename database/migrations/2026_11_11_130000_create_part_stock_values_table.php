<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_stock_values', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('part_id')->nullable();
            $table->dateTime('recorded_at');
            $table->decimal('stock_value', 26, 5);
            $table->index(['dealer_id', 'recorded_at']);
            $table->index(['dealer_id', 'part_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_stock_values');
    }
};
