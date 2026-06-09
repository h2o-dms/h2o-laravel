<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // No nullable column normalizations are required for the current schema snapshot.
    }

    public function down(): void
    {
        // This migration intentionally does not restore the legacy non-null defaults.
    }
};