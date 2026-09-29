<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'chat_email_notifications')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('chat_email_notifications')->default(true)->after('landing_page');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'chat_email_notifications')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('chat_email_notifications');
            });
        }
    }
};
