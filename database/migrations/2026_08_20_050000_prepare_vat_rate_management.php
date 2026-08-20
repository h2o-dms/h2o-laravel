<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vat_types', function (Blueprint $table): void {
            $table->integer('replacement_of_id')->nullable()->after('include_in_tax_report');
            $table->integer('created_by_user_id')->nullable()->after('replacement_of_id');
            $table->integer('updated_by_user_id')->nullable()->after('created_by_user_id');
            $table->timestamp('archived_at')->nullable()->after('updated_by_user_id');
            $table->integer('archived_by_user_id')->nullable()->after('archived_at');
            $table->timestamp('created_at')->nullable()->after('archived_by_user_id');
            $table->timestamp('updated_at')->nullable()->after('created_at');

            $table->index(['dealer_id', 'status', 'type'], 'vat_types_dealer_status_type_index');
            $table->index(['dealer_id', 'status', 'scheme'], 'vat_types_dealer_status_scheme_index');
            $table->foreign('replacement_of_id', 'vat_types_replacement_of_foreign')
                ->references('id')->on('vat_types')->nullOnDelete();
            $table->foreign('created_by_user_id', 'vat_types_created_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by_user_id', 'vat_types_updated_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('archived_by_user_id', 'vat_types_archived_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });

        DB::table('vat_types')
            ->where('status', 'inactive')
            ->update([
                'status' => 'archived',
                'archived_at' => DB::raw('CURRENT_TIMESTAMP'),
            ]);

        DB::table('vat_types')->where('parts', false)->update(['parts_type' => null]);
        DB::table('vat_types')->update([
            'created_at' => DB::raw('CURRENT_TIMESTAMP'),
            'updated_at' => DB::raw('CURRENT_TIMESTAMP'),
        ]);
    }

    public function down(): void
    {
        DB::table('vat_types')->where('status', 'archived')->update(['status' => 'inactive']);

        Schema::table('vat_types', function (Blueprint $table): void {
            $table->dropForeign('vat_types_replacement_of_foreign');
            $table->dropForeign('vat_types_created_by_foreign');
            $table->dropForeign('vat_types_updated_by_foreign');
            $table->dropForeign('vat_types_archived_by_foreign');
            $table->dropIndex('vat_types_dealer_status_type_index');
            $table->dropIndex('vat_types_dealer_status_scheme_index');
            $table->dropColumn([
                'replacement_of_id',
                'created_by_user_id',
                'updated_by_user_id',
                'archived_at',
                'archived_by_user_id',
                'created_at',
                'updated_at',
            ]);
        });
    }
};
