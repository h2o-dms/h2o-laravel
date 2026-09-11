<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('quotes', 'printed_at')) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->dateTime('printed_at')->nullable()->after('sent_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('quotes', 'printed_at')) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->dropColumn('printed_at');
            });
        }
    }
};
