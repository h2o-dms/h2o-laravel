<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OPERATIONAL_STATUSES = ['active', 'awaiting approval', 'closed'];

    public function up(): void
    {
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->string('legacy_status', 100)->nullable()->after('status');
        });

        DB::table('job_cards')
            ->whereNotIn(DB::raw('LOWER(TRIM(status))'), self::OPERATIONAL_STATUSES)
            ->update([
                'legacy_status' => DB::raw('status'),
                'status' => 'archived',
                'archived' => 1,
            ]);

        foreach (self::OPERATIONAL_STATUSES as $status) {
            DB::table('job_cards')
                ->whereRaw('LOWER(TRIM(status)) = ?', [$status])
                ->update(['status' => $status]);
        }
    }

    public function down(): void
    {
        DB::table('job_cards')
            ->whereNotNull('legacy_status')
            ->update([
                'status' => DB::raw('legacy_status'),
                'archived' => 0,
            ]);

        Schema::table('job_cards', function (Blueprint $table): void {
            $table->dropColumn('legacy_status');
        });
    }
};
