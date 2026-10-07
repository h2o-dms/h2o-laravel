<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dealer_api_credentials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id')->unique();
            $table->boolean('enabled')->default(false);
            $table->char('token_hash', 64)->nullable()->unique();
            $table->string('token_suffix', 8)->nullable();
            $table->uuid('token_version')->nullable();
            $table->json('allowed_ips');
            $table->json('scopes');
            $table->timestamps();
        });
        Schema::create('dealer_api_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id')->index();
            $table->string('ip', 45);
            $table->string('resource', 100);
            $table->unsignedSmallInteger('status');
            $table->timestamp('created_at')->index();
        });
        Schema::create('gowan_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id')->unique();
            $table->string('dealer_code', 40)->nullable()->unique();
            $table->string('dealer_name', 150)->nullable();
            $table->boolean('enabled')->default(false);
            $table->boolean('scheduled')->default(false);
            $table->boolean('sftp_enabled')->default(false);
            $table->json('part_franchises')->nullable();
            $table->timestamps();
        });
        Schema::create('gowan_exports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id')->index();
            $table->uuid('request_uuid')->unique();
            $table->string('dataset', 20);
            $table->date('from_date');
            $table->date('to_date');
            $table->json('settings_snapshot');
            $table->string('status', 20)->default('queued');
            $table->string('delivery_status', 20)->default('not_sent');
            $table->string('path')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->string('error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['dealer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gowan_exports');
        Schema::dropIfExists('gowan_settings');
        Schema::dropIfExists('dealer_api_logs');
        Schema::dropIfExists('dealer_api_credentials');
    }
};
