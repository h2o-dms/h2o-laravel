<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereRaw('LOWER(TRIM(type)) = ?', ['salesperson'])
            ->update(['type' => 'sales executive']);

        DB::table('users')
            ->whereRaw('LOWER(TRIM(permissions)) = ?', ['salesperson'])
            ->update(['permissions' => 'sales executive']);
    }

    public function down(): void
    {
        // Original salesperson values cannot be distinguished after normalization.
    }
};
