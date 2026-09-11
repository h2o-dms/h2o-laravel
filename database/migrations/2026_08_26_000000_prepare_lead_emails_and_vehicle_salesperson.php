<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_emails')) {
            Schema::create('lead_emails', function (Blueprint $table): void {
                $table->integer('id', true);
                $table->integer('dealer_id')->nullable();
                $table->string('message_id')->nullable()->unique('lead_emails_message_id_unique');
                $table->string('from_address')->nullable();
                $table->string('reply_to_address')->nullable();
                $table->string('subject')->nullable();
                $table->text('body')->nullable();
                $table->integer('lead_id')->nullable();
                $table->timestamp('received_at')->nullable()->useCurrent();
                $table->string('status', 15)->default('imported');
                $table->index(['dealer_id', 'lead_id', 'received_at'], 'lead_emails_dealer_lead_date_index');
            });
        }

        if (! Schema::hasColumn('vehicles', 'salesperson_id')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->integer('salesperson_id')->nullable()->after('dealer_id');
            });
        } else {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->integer('salesperson_id')->nullable()->change();
            });
        }

        if (! Schema::hasIndex('vehicles', 'vehicles_dealer_salesperson_index')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->index(['dealer_id', 'salesperson_id'], 'vehicles_dealer_salesperson_index');
            });
        }

        if (Schema::hasTable('options')) {
            DB::table('options')->whereRaw('LOWER(TRIM(title)) = ?', ['imap secret'])->delete();
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicles', 'salesperson_id')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->dropIndex('vehicles_dealer_salesperson_index');
                $table->dropColumn('salesperson_id');
            });
        }

        Schema::dropIfExists('lead_emails');
    }
};
