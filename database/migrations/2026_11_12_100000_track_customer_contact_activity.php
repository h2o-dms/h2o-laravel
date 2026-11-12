<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->date('last_mailshot_on')->nullable();
            $table->dateTime('last_customer_email_at')->nullable();
        });
        Schema::table('emails', fn (Blueprint $table) => $table->index(['dealer_id', 'status', 'sent_at'], 'emails_dealer_sent_at_index'));
    }

    public function down(): void
    {
        Schema::table('emails', fn (Blueprint $table) => $table->dropIndex('emails_dealer_sent_at_index'));
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn(['last_mailshot_on', 'last_customer_email_at']));
    }
};
