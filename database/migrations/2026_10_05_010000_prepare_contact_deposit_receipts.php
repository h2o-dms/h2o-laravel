<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_deposits', function (Blueprint $table): void {
            $table->string('note', 50)->nullable()->change();
            $table->uuid('request_uuid')->nullable();
            $table->unique(['dealer_id', 'request_uuid'], 'contact_deposit_receipt_request');
        });
    }

    public function down(): void
    {
        Schema::table('contact_deposits', function (Blueprint $table): void {
            $table->dropUnique('contact_deposit_receipt_request');
            $table->dropColumn('request_uuid');
        });
    }
};
