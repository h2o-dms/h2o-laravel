<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conversations') || ! Schema::hasTable('conversation_messages')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `conversations` MODIFY `type` ENUM('direct','group','system') NOT NULL DEFAULT 'direct'");
            DB::statement('ALTER TABLE `conversation_messages` MODIFY `author_id` INT NULL');

            return;
        }

        Schema::table('conversations', function (Blueprint $table): void {
            $table->string('type')->default('direct')->change();
        });
        Schema::table('conversation_messages', function (Blueprint $table): void {
            $table->integer('author_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('conversations')) {
            return;
        }

        DB::table('conversations')->where('type', 'system')->update(['type' => 'direct']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `conversations` MODIFY `type` ENUM('direct','group') NOT NULL DEFAULT 'direct'");
        }
    }
};
