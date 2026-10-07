<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emails', function (Blueprint $table): void {
            $table->dateTime('send_at')->nullable()->useCurrent()->change();
        });
    }

    public function down(): void
    {
        // Unknown legacy send dates must remain nullable.
    }
};
