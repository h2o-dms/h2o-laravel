<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table): void {
            $table->timestamp('completed_at')->nullable()->after('status');
            $table->integer('completed_by_user_id')->nullable()->after('completed_at');
            $table->timestamps();

            $table->foreign('completed_by_user_id', 'reminders_completed_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->string('direct_key', 50)->nullable()->after('type');
            $table->integer('created_by_user_id')->nullable()->after('dealer_id');
            $table->timestamps();

            $table->foreign('created_by_user_id', 'conversations_created_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });

        $this->normalizeDirectConversations();

        Schema::table('conversations', function (Blueprint $table): void {
            $table->unique(['dealer_id', 'direct_key'], 'conversations_dealer_direct_unique');
        });

        Schema::create('conversation_attachments', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('message_id');
            $table->string('disk', 50)->default('local');
            $table->string('storage_key');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamps();

            $table->unique('message_id');
            $table->index(['dealer_id', 'created_at']);
            $table->foreign('dealer_id')->references('id')->on('dealers')->restrictOnDelete();
            $table->foreign('message_id')->references('id')->on('conversation_messages')->cascadeOnDelete();
        });

        Schema::create('user_notifications', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->integer('user_id');
            $table->string('type', 80);
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link', 1000)->nullable();
            $table->json('data')->nullable();
            $table->string('dedupe_key', 190)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'dedupe_key'], 'user_notifications_dedupe_unique');
            $table->index(['user_id', 'read_at', 'created_at'], 'user_notifications_inbox_index');
            $table->foreign('dealer_id')->references('id')->on('dealers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('reminder_email_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->integer('reminder_id');
            $table->integer('user_id');
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['reminder_id', 'user_id']);
            $table->foreign('reminder_id')->references('id')->on('reminders')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_email_deliveries');
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('conversation_attachments');

        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropUnique('conversations_dealer_direct_unique');
            $table->dropForeign('conversations_created_by_user_id_foreign');
            $table->dropColumn(['direct_key', 'created_by_user_id', 'created_at', 'updated_at']);
        });

        Schema::table('reminders', function (Blueprint $table): void {
            $table->dropForeign('reminders_completed_by_user_id_foreign');
            $table->dropColumn(['completed_at', 'completed_by_user_id', 'created_at', 'updated_at']);
        });
    }

    private function normalizeDirectConversations(): void
    {
        $directConversations = DB::table('conversations')
            ->where('type', 'direct')
            ->where('status', 'active')
            ->orderBy('id')
            ->get(['id', 'dealer_id']);

        $canonicalByKey = [];

        foreach ($directConversations as $conversation) {
            $userIds = DB::table('conversation_user')
                ->where('conversation_id', $conversation->id)
                ->orderBy('user_id')
                ->pluck('user_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values();

            if ($userIds->count() !== 2) {
                continue;
            }

            $directKey = $userIds->implode(':');
            $scopeKey = $conversation->dealer_id.':'.$directKey;

            if (! isset($canonicalByKey[$scopeKey])) {
                $canonicalByKey[$scopeKey] = (int) $conversation->id;
                DB::table('conversations')->where('id', $conversation->id)->update(['direct_key' => $directKey]);

                continue;
            }

            $canonicalId = $canonicalByKey[$scopeKey];
            DB::table('conversation_messages')->where('conversation_id', $conversation->id)
                ->update(['conversation_id' => $canonicalId]);
            DB::table('conversations')->where('id', $conversation->id)
                ->update(['status' => 'archived', 'direct_key' => null]);
        }
    }
};
