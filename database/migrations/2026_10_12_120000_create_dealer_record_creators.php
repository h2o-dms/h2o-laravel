<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dealer_record_creators', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('user_id');
            $table->string('module', 30);
            $table->unsignedBigInteger('record_id');
            $table->dateTime('created_at');
            $table->unique(['module', 'record_id']);
            $table->index(['dealer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_record_creators');
    }
};
