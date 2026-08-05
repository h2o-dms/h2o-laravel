<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->renameColumn('type', 'status');
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->string('source', 30)->nullable()->after('status')->index();
            $table->timestamp('closed_at')->nullable()->after('created_date');
            $table->timestamp('converted_at')->nullable()->after('closed_at');
            $table->timestamp('updated_at')->nullable()->after('converted_at');
            $table->index(
                ['dealer_id', 'status', 'salesperson_id'],
                'leads_dealer_status_salesperson_index',
            );
            $table->index(['dealer_id', 'email'], 'leads_dealer_email_index');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropIndex('leads_dealer_status_salesperson_index');
            $table->dropIndex('leads_dealer_email_index');
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'closed_at', 'converted_at', 'updated_at']);
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->renameColumn('status', 'type');
        });
    }
};
