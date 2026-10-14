<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emails', function (Blueprint $table): void {
            $table->string('status', 32)->default('unsent')->change();
            $table->string('person_type', 35)->nullable()->change();
            $table->text('c_c')->nullable()->change();
            $table->longText('content')->change();
        });
    }

    public function down(): void
    {
        // Keep the wider columns: shrinking them can truncate history or turn an
        // unconfirmed delivery into an unsent email that could be sent twice.
    }
};
