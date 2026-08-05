<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('contacts')
            ->whereRaw('LOWER(TRIM(status)) IN (?, ?)', ['contact', 'supplier'])
            ->update(['status' => 'active']);
    }

    public function down(): void
    {
        // Legacy status values cannot be reconstructed after normalization.
    }
};
