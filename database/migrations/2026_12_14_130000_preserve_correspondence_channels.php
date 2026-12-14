<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('emails', 'channel')) {
            Schema::table('emails', fn (Blueprint $table) => $table->enum('channel', ['email', 'sms'])->default('email'));
        }
        if (! Schema::hasColumn('emails', 'sender')) {
            Schema::table('emails', fn (Blueprint $table) => $table->string('sender', 15)->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('emails', fn (Blueprint $table) => $table->dropColumn(['channel', 'sender']));
    }
};
