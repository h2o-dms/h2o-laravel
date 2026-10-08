<?php

use App\JobCards\LegacyTimeLogDates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_time_logs', fn (Blueprint $table) => $table->dateTime('legacy_end_local')->nullable());

        $source = config('database.connections.legacy_mysql', []);
        $target = DB::connection()->getConfig();
        if (DB::connection()->getDriverName() !== 'mysql' || blank($source['database'] ?? null)
            || ($source['host'] ?? null) !== ($target['host'] ?? null) || ($source['port'] ?? null) != ($target['port'] ?? null)) {
            return;
        }
        // Existing installations can repair only a visible local copy of the raw source.
        $exists = DB::selectOne('SELECT COUNT(*) count FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?', [$source['database'], 'sys_dealer_schedule_timelog']);
        if ((int) $exists->count > 0) {
            app(LegacyTimeLogDates::class)->normalize($source['database'].'.sys_dealer_schedule_timelog');
        }
    }

    public function down(): void
    {
        // Preserve normalized UTC timestamps when removing the import audit column.
        Schema::table('schedule_time_logs', fn (Blueprint $table) => $table->dropColumn('legacy_end_local'));
    }
};
