<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('email_templates', 'channel')) {
            Schema::table('email_templates', fn (Blueprint $table) => $table->string('channel', 10)->default('email'));
        }
        if (! Schema::hasTable('sms_senders')) {
            Schema::create('sms_senders', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('dealer_id');
                $table->string('label', 100);
                $table->string('value', 15);
                $table->string('status', 20)->default('active');
                $table->unique(['dealer_id', 'value']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_senders');
        Schema::table('email_templates', fn (Blueprint $table) => $table->dropColumn('channel'));
    }
};
