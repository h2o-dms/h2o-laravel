<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_settings', fn (Blueprint $table) => $table->json('dealer_welcome_template')->nullable());
    }

    public function down(): void
    {
        Schema::table('mail_settings', fn (Blueprint $table) => $table->dropColumn('dealer_welcome_template'));
    }
};
