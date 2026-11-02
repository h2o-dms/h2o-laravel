<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('costs', function (Blueprint $table): void {
            $table->string('category_key', 35)->default('other')->after('category');
            $table->timestamp('created_at')->nullable()->after('xero_code');
            $table->timestamp('updated_at')->nullable()->after('created_at');

            $table->index(
                ['dealer_id', 'status', 'category_key'],
                'costs_dealer_status_category_index',
            );
            $table->index(
                ['dealer_id', 'name'],
                'costs_dealer_name_index',
            );
        });

        DB::table('costs')->where('status', 'inactive')->update(['status' => 'archived']);

        foreach ([
            'Administration' => ['administration', 'Administration'],
            'Overheads' => ['overhead', 'Overheads'],
            'Transactions' => ['transactions', 'Transactions'],
            'Quote Add ons' => ['quote_add_on', 'Quote Add-ons'],
            'Reconditioning' => ['reconditioning', 'Reconditioning'],
            'Service Aftersales' => ['service_aftersales', 'Service Aftersales'],
            'Taxes & Charges' => ['taxes_and_charges', 'Taxes & Charges'],
            'Taxes &amp; Charges' => ['taxes_and_charges', 'Taxes & Charges'],
            'Warranty' => ['warranty', 'Warranty'],
        ] as $legacyCategory => [$categoryKey, $categoryName]) {
            DB::table('costs')
                ->where('category', $legacyCategory)
                ->update([
                    'category_key' => $categoryKey,
                    'category' => $categoryName,
                ]);
        }
    }

    public function down(): void
    {
        DB::table('costs')->where('status', 'archived')->update(['status' => 'inactive']);

        Schema::table('costs', function (Blueprint $table): void {
            $table->dropIndex('costs_dealer_status_category_index');
            $table->dropIndex('costs_dealer_name_index');
            $table->dropColumn(['category_key', 'created_at', 'updated_at']);
        });
    }
};
