<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('finance_companies', 'payment_partners');

        Schema::table('payment_partners', function (Blueprint $table): void {
            $table->renameColumn('xero_id', 'xero_contact_id');
            $table->boolean('supports_sales_finance')->default(false)->after('phone_number');
            $table->boolean('supports_warranty_claims')->default(false)->after('supports_sales_finance');
            $table->timestamp('created_at')->nullable()->after('xero_contact_id');
            $table->timestamp('updated_at')->nullable()->after('created_at');
            $table->timestamp('archived_at')->nullable()->after('updated_at');
            $table->integer('created_by_user_id')->nullable()->after('archived_at');
            $table->integer('updated_by_user_id')->nullable()->after('created_by_user_id');
            $table->integer('archived_by_user_id')->nullable()->after('updated_by_user_id');
        });

        DB::table('payment_partners')
            ->select(['id', 'send_invoice', 'warranty'])
            ->orderBy('id')
            ->get()
            ->each(function (object $partner): void {
                DB::table('payment_partners')->where('id', $partner->id)->update([
                    'supports_sales_finance' => in_array(strtolower(trim((string) $partner->send_invoice)), ['1', 'on', 'yes', 'true'], true),
                    'supports_warranty_claims' => (bool) $partner->warranty,
                ]);
            });

        DB::table('payment_partners')
            ->where('status', 'inactive')
            ->update(['status' => 'archived']);
        DB::table('payment_partners')
            ->where('xero_contact_id', '')
            ->update(['xero_contact_id' => null]);

        $orphanPartnerIds = DB::table('payment_partners')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('dealers')
                    ->whereColumn('dealers.id', 'payment_partners.dealer_id');
            })
            ->pluck('id');

        if ($orphanPartnerIds->isNotEmpty()) {
            DB::table('job_cards')
                ->whereIn('warranty_partner_id', $orphanPartnerIds)
                ->update(['warranty_partner_id' => null]);
            DB::table('payment_partners')->whereIn('id', $orphanPartnerIds)->delete();
        }

        Schema::table('payment_partners', function (Blueprint $table): void {
            $table->dropColumn(['send_invoice', 'warranty']);
            $table->index(['dealer_id', 'status', 'name'], 'payment_partners_dealer_status_name_index');
            $table->index(
                ['dealer_id', 'status', 'supports_sales_finance'],
                'payment_partners_sales_finance_index',
            );
            $table->index(
                ['dealer_id', 'status', 'supports_warranty_claims'],
                'payment_partners_warranty_claims_index',
            );
            $table->foreign('dealer_id', 'payment_partners_dealer_id_foreign')
                ->references('id')->on('dealers')->restrictOnDelete();
            $table->foreign('created_by_user_id', 'payment_partners_created_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by_user_id', 'payment_partners_updated_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('archived_by_user_id', 'payment_partners_archived_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_partners', function (Blueprint $table): void {
            $table->dropForeign('payment_partners_dealer_id_foreign');
            $table->dropForeign('payment_partners_created_by_foreign');
            $table->dropForeign('payment_partners_updated_by_foreign');
            $table->dropForeign('payment_partners_archived_by_foreign');
            $table->dropIndex('payment_partners_dealer_status_name_index');
            $table->dropIndex('payment_partners_sales_finance_index');
            $table->dropIndex('payment_partners_warranty_claims_index');
            $table->string('send_invoice', 3)->nullable()->default('')->after('phone_number');
            $table->boolean('warranty')->default(false)->after('xero_contact_id');
        });

        DB::table('payment_partners')
            ->select(['id', 'supports_sales_finance', 'supports_warranty_claims'])
            ->orderBy('id')
            ->get()
            ->each(function (object $partner): void {
                DB::table('payment_partners')->where('id', $partner->id)->update([
                    'send_invoice' => $partner->supports_sales_finance ? 'on' : '',
                    'warranty' => (bool) $partner->supports_warranty_claims,
                ]);
            });

        Schema::table('payment_partners', function (Blueprint $table): void {
            $table->dropColumn([
                'supports_sales_finance',
                'supports_warranty_claims',
                'created_at',
                'updated_at',
                'archived_at',
                'created_by_user_id',
                'updated_by_user_id',
                'archived_by_user_id',
            ]);
            $table->renameColumn('xero_contact_id', 'xero_id');
        });

        Schema::rename('payment_partners', 'finance_companies');
    }
};
