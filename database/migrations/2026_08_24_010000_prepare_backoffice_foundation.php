<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealers', function (Blueprint $table): void {
            $table->string('reply_to_name')->nullable()->after('email');
            $table->string('reply_to_email')->nullable()->after('reply_to_name');
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->text('description')->nullable()->after('nickname');
            $table->json('features')->nullable()->after('description');
            $table->string('status', 35)->default('active')->after('currency')->index();
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable()->after('period_end');
            $table->text('notes')->nullable()->after('cancelled_at');
        });

        Schema::create('mail_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('mailer', 35)->default('smtp');
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->default(587);
            $table->string('scheme', 20)->nullable();
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->string('from_name');
            $table->string('from_address');
            $table->integer('updated_by_user_id')->nullable();
            $table->timestamps();

            $table->foreign('updated_by_user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::create('admin_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->integer('actor_user_id')->nullable();
            $table->integer('dealer_id')->nullable();
            $table->string('action', 100)->index();
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['subject_type', 'subject_id']);
            $table->foreign('actor_user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            $table->foreign('dealer_id')
                ->references('id')
                ->on('dealers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('mail_settings');

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['cancelled_at', 'notes']);
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn(['description', 'features', 'status']);
        });

        Schema::table('dealers', function (Blueprint $table): void {
            $table->dropColumn(['reply_to_name', 'reply_to_email']);
        });
    }
};
