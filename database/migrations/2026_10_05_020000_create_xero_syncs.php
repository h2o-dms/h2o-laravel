<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xero_syncs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('dealer_id')->index();
            $table->string('entity_type', 30);
            $table->unsignedBigInteger('entity_id');
            $table->string('tenant_id', 100);
            $table->string('endpoint', 30);
            $table->json('payload');
            $table->uuid('request_key');
            $table->string('status', 30)->default('prepared');
            $table->timestamp('first_sent_at')->nullable();
            $table->string('remote_id', 100)->nullable();
            $table->string('remote_number')->nullable();
            $table->text('error')->nullable();
            $table->json('remote_state')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['dealer_id', 'entity_type', 'entity_id']);
        });
        Schema::create('xero_sync_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('xero_sync_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->string('status', 30);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xero_sync_attempts');
        Schema::dropIfExists('xero_syncs');
    }
};
