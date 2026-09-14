<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_card_activities', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('job_card_id');
            $table->integer('actor_user_id')->nullable();
            $table->string('actor_name_snapshot');
            $table->string('action', 80);
            $table->string('category', 35);
            $table->string('summary', 500);
            $table->json('changes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');

            $table->index(['job_card_id', 'created_at']);
            $table->index(['dealer_id', 'created_at']);
            $table->foreign('dealer_id')->references('id')->on('dealers')->restrictOnDelete();
            $table->foreign('job_card_id')->references('id')->on('job_cards')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_card_activities');
    }
};
