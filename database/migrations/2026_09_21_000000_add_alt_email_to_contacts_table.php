<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contacts') && ! Schema::hasColumn('contacts', 'alt_email')) {
            Schema::table('contacts', function (Blueprint $table): void {
                $table->string('alt_email')->nullable()->after('email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contacts') && Schema::hasColumn('contacts', 'alt_email')) {
            Schema::table('contacts', function (Blueprint $table): void {
                $table->dropColumn('alt_email');
            });
        }
    }
};
