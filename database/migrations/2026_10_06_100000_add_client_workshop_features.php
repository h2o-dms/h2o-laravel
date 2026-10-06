<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contacts', 'merged_into_contact_id')) {
            Schema::table('contacts', fn (Blueprint $table) => $table->unsignedBigInteger('merged_into_contact_id')->nullable()->index());
        }
        if (! Schema::hasTable('links')) {
            Schema::create('links', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('dealer_id')->index();
                $table->unsignedBigInteger('contact_id')->index();
                $table->unsignedBigInteger('vehicle_id')->nullable();
                foreach (['registration', 'make', 'model', 'trim', 'vin', 'previous_registration'] as $column) {
                    $table->string($column)->nullable();
                }
                $table->dateTime('saved')->nullable();
            });
        }
        if (! Schema::hasColumn('links', 'status')) {
            Schema::table('links', fn (Blueprint $table) => $table->string('status', 20)->default('active'));
        }
        if (! Schema::hasTable('emails')) {
            Schema::create('emails', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('dealer_id')->index();
                $table->unsignedBigInteger('person')->nullable();
                $table->string('person_type', 35)->nullable();
                foreach (['to', 'to_name', 'reply_to', 'subject', 'status', 'unique', 'attachment'] as $column) {
                    $table->string($column)->nullable();
                }
                $table->text('c_c')->nullable();
                $table->longText('content')->nullable();
                foreach (['send_at', 'sent_at', 'created_at'] as $column) {
                    $table->dateTime($column)->nullable();
                }
            });
        }
        if (! Schema::hasColumn('emails', 'request_uuid')) {
            Schema::table('emails', function (Blueprint $table): void {
                $table->uuid('request_uuid')->nullable()->unique();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->unsignedBigInteger('financial_document_id')->nullable()->index();
            });
        }
        if (! Schema::hasColumn('contact_deposits', 'sale_id')) {
            Schema::table('contact_deposits', fn (Blueprint $table) => $table->unsignedBigInteger('sale_id')->nullable()->index());
        }
        if (! Schema::hasTable('job_cards_templates')) {
            Schema::create('job_cards_templates', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('dealer_id')->index();
                $table->string('title');
                $table->string('status', 20)->default('active');
                $table->longText('lines')->nullable();
                $table->longText('faults')->nullable();
            });
        }
        if (Schema::hasTable('job_card_work_categories') && ! Schema::hasColumn('job_card_work_categories', 'dealer_id')) {
            Schema::table('job_card_work_categories', function (Blueprint $table): void {
                $table->unsignedBigInteger('dealer_id')->nullable()->index();
            });
        }
        if (Schema::hasTable('job_card_work_categories')) {
            foreach (['job_status' => 'active', 'mandatory' => 'no'] as $column => $default) {
                if (! Schema::hasColumn('job_card_work_categories', $column)) {
                    Schema::table('job_card_work_categories', fn (Blueprint $table) => $table->string($column, 20)->default($default));
                }
            }
        }
    }

    public function down(): void
    {
        // Imported legacy records are retained when rolling back this additive migration.
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('merged_into_contact_id'));
        Schema::table('links', fn (Blueprint $table) => $table->dropColumn('status'));
        Schema::table('emails', function (Blueprint $table): void {
            $table->dropUnique(['request_uuid']);
            $table->dropColumn(['request_uuid', 'actor_user_id', 'financial_document_id']);
        });
        Schema::table('contact_deposits', fn (Blueprint $table) => $table->dropColumn('sale_id'));
        if (Schema::hasColumn('job_card_work_categories', 'dealer_id')) {
            Schema::table('job_card_work_categories', fn (Blueprint $table) => $table->dropColumn('dealer_id'));
        }
    }
};
