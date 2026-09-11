<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $messageIdIndex = collect(Schema::getIndexes('lead_emails'))
            ->first(static fn (array $index): bool => ($index['unique'] ?? false)
                && ($index['columns'] ?? []) === ['message_id']);

        if (is_array($messageIdIndex)) {
            Schema::table('lead_emails', function (Blueprint $table) use ($messageIdIndex): void {
                $table->dropUnique((string) $messageIdIndex['name']);
            });
        }

        Schema::table('lead_emails', function (Blueprint $table): void {
            $table->string('provider', 35)->nullable()->after('message_id');
            $table->unsignedSmallInteger('attempts')->default(0)->after('status');
            $table->text('failure_reason')->nullable()->after('attempts');
            $table->timestamp('processed_at')->nullable()->after('failure_reason');
            $table->unique(['dealer_id', 'message_id'], 'lead_emails_dealer_message_unique');
            $table->index(['dealer_id', 'status', 'received_at'], 'lead_emails_dealer_status_received_index');
        });
    }

    public function down(): void
    {
        Schema::table('lead_emails', function (Blueprint $table): void {
            $table->dropIndex('lead_emails_dealer_status_received_index');
            $table->dropUnique('lead_emails_dealer_message_unique');
            $table->dropColumn(['provider', 'attempts', 'failure_reason', 'processed_at']);
            $table->unique('message_id', 'lead_emails_message_id_unique');
        });
    }
};
