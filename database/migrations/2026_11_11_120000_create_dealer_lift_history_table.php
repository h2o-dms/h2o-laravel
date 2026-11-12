<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dealer_lift_history', function (Blueprint $table): void {
            $table->integer('dealer_id');
            $table->date('effective_from');
            $table->unsignedSmallInteger('lift_count');
            $table->integer('recorded_by');
            $table->timestamp('recorded_at');
            $table->primary(['dealer_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_lift_history');
    }
};
