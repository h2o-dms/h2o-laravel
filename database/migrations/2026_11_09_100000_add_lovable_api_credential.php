<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealer_api_credentials', function (Blueprint $table): void {
            $table->string('lovable_token_hash', 64)->nullable()->unique();
            $table->string('lovable_token_suffix', 8)->nullable();
            $table->uuid('lovable_token_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dealer_api_credentials', function (Blueprint $table): void {
            $table->dropUnique(['lovable_token_hash']);
            $table->dropColumn(['lovable_token_hash', 'lovable_token_suffix', 'lovable_token_version']);
        });
    }
};
