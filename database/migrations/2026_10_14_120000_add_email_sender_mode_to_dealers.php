<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dealers', 'email_sender_mode')) {
            Schema::table('dealers', function (Blueprint $table): void {
                $table->string('email_sender_mode', 30)->default('dealer');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('dealers', 'email_sender_mode')) {
            Schema::table('dealers', function (Blueprint $table): void {
                $table->dropColumn('email_sender_mode');
            });
        }
    }
};
