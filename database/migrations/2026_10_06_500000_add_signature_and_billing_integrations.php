<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('docusign_connections', function (Blueprint $t) {
            $t->id();
            $t->integer('dealer_id')->unique();
            $t->string('account_id');
            $t->string('account_name')->nullable();
            $t->string('base_uri');
            $t->text('access_token');
            $t->text('refresh_token');
            $t->timestamp('expires_at');
            $t->timestamps();
        });
        Schema::create('signature_envelopes', function (Blueprint $t) {
            $t->id();
            $t->integer('dealer_id')->index();
            $t->string('source_type', 30);
            $t->integer('source_id');
            $t->string('account_id');
            $t->uuid('request_uuid')->unique();
            $t->string('fingerprint', 64);
            $t->string('envelope_id')->nullable();
            $t->string('recipient_email');
            $t->string('recipient_name');
            $t->string('subject');
            $t->string('status', 30)->default('pending');
            $t->longText('document_content');
            $t->integer('sent_by');
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['dealer_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        foreach (['signature_envelopes', 'docusign_connections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
