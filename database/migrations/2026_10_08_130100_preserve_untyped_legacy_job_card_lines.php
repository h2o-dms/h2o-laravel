<?php

use App\JobCards\LegacyJobCardLineTypes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_cards_lines', fn (Blueprint $table) => $table->string('legacy_item_type', 20)->nullable());
        $source = config('database.connections.legacy_mysql', []);
        $target = DB::connection()->getConfig();
        if (DB::connection()->getDriverName() !== 'mysql' || blank($source['database'] ?? null)
            || ($source['host'] ?? null) !== ($target['host'] ?? null) || ($source['port'] ?? null) != ($target['port'] ?? null)) {
            return;
        }
        $exists = DB::selectOne('SELECT COUNT(*) count FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?', [$source['database'], 'sys_dealer_job_cards_lines']);
        if ((int) $exists->count > 0) {
            app(LegacyJobCardLineTypes::class)->preserve($source['database']);
        }
    }

    public function down(): void
    {
        Schema::table('job_cards_lines', fn (Blueprint $table) => $table->dropColumn('legacy_item_type'));
    }
};
