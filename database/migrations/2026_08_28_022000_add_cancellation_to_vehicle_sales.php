<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable()->after('financial_document_id');
            $table->integer('cancelled_by_user_id')->nullable()->after('cancelled_at');
            $table->string('cancellation_reason', 1000)->nullable()->after('cancelled_by_user_id');

            $table->foreign('cancelled_by_user_id', 'sales_cancelled_by_user_foreign')
                ->references('id')->on('users')->restrictOnDelete();
            $table->index(['dealer_id', 'status', 'cancelled_at'], 'sales_dealer_status_cancelled_index');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropIndex('sales_dealer_status_cancelled_index');
            $table->dropForeign('sales_cancelled_by_user_foreign');
            $table->dropColumn(['cancelled_at', 'cancelled_by_user_id', 'cancellation_reason']);
        });
    }
};
