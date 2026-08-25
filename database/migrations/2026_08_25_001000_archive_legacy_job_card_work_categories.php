<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LEGACY_WORKFLOW_CATEGORIES = [
        'Active Job Cards 2',
        'Active Jobs',
        'Closed Job Cards',
    ];

    public function up(): void
    {
        DB::table('job_card_work_categories')
            ->whereIn('name', self::LEGACY_WORKFLOW_CATEGORIES)
            ->where('status', 'active')
            ->update(['status' => 'archived']);
    }

    public function down(): void
    {
        DB::table('job_card_work_categories')
            ->whereIn('name', self::LEGACY_WORKFLOW_CATEGORIES)
            ->where('status', 'archived')
            ->update(['status' => 'active']);
    }
};
