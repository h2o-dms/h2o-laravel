<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('dealer_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('report_id');
            $table->json('definition');
            $table->date('from_date');
            $table->date('to_date');
            $table->string('status', 20)->default('queued');
            $table->string('filename');
            $table->string('path')->nullable();
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('total_rows')->nullable();
            $table->boolean('truncated')->default(false);
            $table->string('error', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->index(['dealer_id', 'user_id', 'report_id', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
