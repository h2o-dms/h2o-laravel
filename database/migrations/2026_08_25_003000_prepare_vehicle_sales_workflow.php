<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('sales')->whereRaw("LOWER(TRIM(status)) = 'booked'")->update([
            'status' => 'awaiting invoice',
        ]);

        Schema::table('sales', function (Blueprint $table): void {
            $table->integer('payment_partner_id')->nullable()->after('customer_id');
            $table->json('finance_details')->nullable()->after('payment_partner_id');

            $table->foreign('payment_partner_id', 'sales_payment_partner_id_foreign')
                ->references('id')
                ->on('payment_partners')
                ->nullOnDelete();
            $table->index(['dealer_id', 'status', 'date'], 'sales_dealer_status_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropIndex('sales_dealer_status_date_index');
            $table->dropForeign('sales_payment_partner_id_foreign');
            $table->dropColumn(['payment_partner_id', 'finance_details']);
        });
    }
};
