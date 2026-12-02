<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoice_inboxes')) {
            Schema::create('invoice_inboxes', function (Blueprint $table): void {
                $table->unsignedInteger('dealer_id')->primary();
                $table->string('address', 254)->unique();
                $folder = $table->string('folder', 191)->nullable()->unique();
                if (Schema::getConnection()->getDriverName() === 'mysql') {
                    $folder->collation('utf8mb4_bin');
                }
                $table->boolean('enabled')->default(false);
            });
        }
        if (! Schema::hasTable('incoming_invoices')) {
            Schema::create('incoming_invoices', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('dealer_id');
                $table->char('fingerprint', 64);
                $table->string('filename');
                $table->dateTime('received_at')->useCurrent();
                $table->binary('source_pdf')->nullable();
                $table->binary('combined_pdf')->nullable();
                $table->string('type', 24)->default('');
                $table->string('status', 16)->default('queued');
                $table->mediumText('draft')->nullable();
                $table->string('issue')->nullable();
                $table->boolean('manual_review')->default(false);
                $table->unsignedInteger('revision')->default(0);
                $table->unsignedInteger('approved_by')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->char('approved_reference', 64)->nullable();
                $table->unsignedInteger('record_id')->nullable();
                $table->uuid('xero_id')->nullable();
                $table->uuid('xero_tenant')->nullable();
                $table->char('xero_attempt_key', 64)->nullable();
                $table->dateTime('xero_started_at')->nullable();
                $table->dateTime('xero_attachment_at')->nullable();
                $table->boolean('xero_attachment_failed')->default(false);
                $table->unique(['dealer_id', 'fingerprint']);
                $table->unique(['dealer_id', 'approved_reference']);
                $table->unique(['dealer_id', 'type', 'record_id']);
                $table->index(['dealer_id', 'status', 'id']);
                $table->index(['status', 'id']);
            });
            if (Schema::getConnection()->getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE incoming_invoices MODIFY source_pdf MEDIUMBLOB, MODIFY combined_pdf LONGBLOB');
            }
        }
        if (! Schema::hasTable('invoice_mailbox_cursors')) {
            Schema::create('invoice_mailbox_cursors', function (Blueprint $table): void {
                $table->char('folder_key', 64)->primary();
                $table->unsignedBigInteger('uid_validity');
                $table->unsignedBigInteger('last_uid');
            });
        }
        if (! Schema::hasColumn('incoming_invoices', 'financial_document_id')) {
            Schema::table('incoming_invoices', fn (Blueprint $table) => $table->unsignedBigInteger('financial_document_id')->nullable()->index());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_mailbox_cursors');
        Schema::dropIfExists('incoming_invoices');
        Schema::dropIfExists('invoice_inboxes');
    }
};
