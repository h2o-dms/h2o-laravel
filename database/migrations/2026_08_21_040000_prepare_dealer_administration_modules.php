<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('categories') && ! Schema::hasColumn('categories', 'status')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->string('status', 35)->default('active')->after('order');
                $table->index(['dealer_id', 'status', 'order'], 'categories_dealer_status_order_index');
            });
        }

        if (Schema::hasTable('email_templates') && ! Schema::hasColumn('email_templates', 'status')) {
            Schema::table('email_templates', function (Blueprint $table): void {
                $table->string('status', 35)->default('active')->after('alias');
                $table->index(['dealer_id', 'status'], 'email_templates_dealer_status_index');
            });
        }

        if (Schema::hasTable('custom_fields')) {
            DB::table('custom_fields')->where('section', 'customer')->update(['section' => 'contacts']);
            DB::table('custom_fields')->where('section', 'stock')->update(['section' => 'current stock']);
            DB::table('custom_fields')->where('section', 'sales')->update(['section' => 'sold cars']);
            DB::table('custom_fields')->where('type', 'datepicker')->update(['type' => 'date']);
            DB::table('custom_fields')->where('type', 'traffic')->update(['type' => 'traffic light']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('email_templates') && Schema::hasColumn('email_templates', 'status')) {
            Schema::table('email_templates', function (Blueprint $table): void {
                $table->dropIndex('email_templates_dealer_status_index');
                $table->dropColumn('status');
            });
        }

        if (Schema::hasTable('categories') && Schema::hasColumn('categories', 'status')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->dropIndex('categories_dealer_status_order_index');
                $table->dropColumn('status');
            });
        }
    }
};
