<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reminders')) {
            Schema::create('reminders', function (Blueprint $table): void {
                $table->integer('id', true);
                $table->integer('dealer_id');
                $table->integer('for_user_id');
                $table->integer('created_by_user_id');
                $table->string('title', 100);
                $table->text('notes')->nullable();
                $table->enum('linked_object_type', ['vehicle', 'sale', 'jobcard', 'contact', 'lead'])->nullable();
                $table->integer('linked_object_id')->nullable();
                $table->string('linked_object_label')->nullable();
                $table->timestamp('due_at')->nullable();
                $table->tinyInteger('email_notifications')->default(0);
                $table->timestamp('email_sent_at')->nullable();
                $table->enum('status', ['active', 'completed', 'archived', 'deleted'])->default('active');

                $table->index(
                    ['dealer_id', 'for_user_id', 'status'],
                    'reminders_dealerId_forUserId_status_IDX',
                );
                $table->index(
                    ['dealer_id', 'status', 'due_at'],
                    'reminders_dealerId_status_dueDate_IDX',
                );
                $table->index('created_by_user_id', 'reminders_createdByUserId_IDX');
                $table->index(
                    ['linked_object_type', 'linked_object_id'],
                    'reminders_linked_object_index',
                );

                $table->foreign('dealer_id', 'reminders_dealer_id_foreign')
                    ->references('id')
                    ->on('dealers')
                    ->cascadeOnUpdate()
                    ->restrictOnDelete();
                $table->foreign('for_user_id', 'reminders_for_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnUpdate()
                    ->restrictOnDelete();
                $table->foreign('created_by_user_id', 'reminders_created_by_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnUpdate()
                    ->restrictOnDelete();
            });

            return;
        }

        if (Schema::hasIndex('reminders', 'reminders_linked_object_index')) {
            return;
        }

        Schema::table('reminders', function (Blueprint $table): void {
            $table->index(
                ['linked_object_type', 'linked_object_id'],
                'reminders_linked_object_index',
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('reminders') || ! Schema::hasIndex('reminders', 'reminders_linked_object_index')) {
            return;
        }

        Schema::table('reminders', function (Blueprint $table): void {
            $table->dropIndex('reminders_linked_object_index');
        });
    }
};
