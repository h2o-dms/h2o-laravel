<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('created_at')->nullable()->after('absences');
            $table->timestamp('updated_at')->nullable()->after('created_at');
            $table->timestamp('archived_at')->nullable()->after('updated_at');
            $table->integer('archived_by_user_id')->nullable()->after('archived_at');
            $table->timestamp('password_reset_at')->nullable()->after('archived_by_user_id');
            $table->integer('password_reset_by_user_id')->nullable()->after('password_reset_at');

            $table->index(['dealer_id', 'status', 'type'], 'users_dealer_status_role_index');
            $table->index(['dealer_id', 'status', 'permissions'], 'users_dealer_status_access_index');

            $table->foreign('archived_by_user_id', 'users_archived_by_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            $table->foreign('password_reset_by_user_id', 'users_password_reset_by_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::table('users')
            ->where('status', 'inactive')
            ->update([
                'status' => 'archived',
                'archived_at' => DB::raw('COALESCE(`date`, `admin_date`, CURRENT_TIMESTAMP)'),
            ]);

        DB::table('users')
            ->whereNull('created_at')
            ->update([
                'created_at' => DB::raw('COALESCE(`date`, `admin_date`, CURRENT_TIMESTAMP)'),
                'updated_at' => DB::raw('COALESCE(`date`, `admin_date`, CURRENT_TIMESTAMP)'),
            ]);
    }

    public function down(): void
    {
        DB::table('users')->where('status', 'archived')->update(['status' => 'inactive']);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('users_archived_by_foreign');
            $table->dropForeign('users_password_reset_by_foreign');
            $table->dropIndex('users_dealer_status_role_index');
            $table->dropIndex('users_dealer_status_access_index');
            $table->dropColumn([
                'created_at',
                'updated_at',
                'archived_at',
                'archived_by_user_id',
                'password_reset_at',
                'password_reset_by_user_id',
            ]);
        });
    }
};
