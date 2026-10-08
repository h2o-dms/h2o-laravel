<?php

namespace Tests\Feature;

use App\JobCards\LegacyTimeLogDates;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyTimeLogDatesTest extends TestCase
{
    public function test_import_normalizes_mixed_timezone_intervals_once_and_preserves_native_corrections(): void
    {
        config(['h2o.display_timezone' => 'Europe/Dublin']);
        Schema::create('schedule_time_logs', function (Blueprint $table): void {
            $table->id();
            $table->integer('job_card_id');
            $table->integer('user_id');
            $table->dateTime('start');
            $table->dateTime('end')->nullable();
            $table->dateTime('legacy_end_local')->nullable();
        });
        Schema::create('source_time_logs', function (Blueprint $table): void {
            $table->integer('timeId')->primary();
            $table->integer('timeEvent');
            $table->integer('timeUser');
            $table->dateTime('timeStart');
            $table->dateTime('timeEnd')->nullable();
        });
        foreach ([
            [1, '2026-07-10 08:00:00', '2026-07-10 11:00:00', '2026-07-10 11:00:00'],
            [2, '2026-01-10 08:00:00', '2026-01-10 10:00:00', '2026-01-10 10:00:00'],
            [3, '2026-07-10 08:00:00', '2026-07-10 11:00:00', '2026-07-10 09:30:00'],
            [4, '2026-07-10 08:00:00', null, null],
        ] as [$id, $start, $originalEnd, $currentEnd]) {
            DB::table('source_time_logs')->insert(['timeId' => $id, 'timeEvent' => 10, 'timeUser' => 20, 'timeStart' => $start, 'timeEnd' => $originalEnd]);
            DB::table('schedule_time_logs')->insert(['id' => $id, 'job_card_id' => 10, 'user_id' => 20, 'start' => $start, 'end' => $currentEnd]);
        }
        DB::table('schedule_time_logs')->insert(['id' => 5, 'job_card_id' => 10, 'user_id' => 20, 'start' => '2026-07-10 08:00:00', 'end' => '2026-07-10 10:00:00']);
        $normalizer = app(LegacyTimeLogDates::class);
        self::assertSame(2, $normalizer->normalize('source_time_logs'));
        self::assertSame(0, $normalizer->normalize('source_time_logs'));
        $this->assertDatabaseHas('schedule_time_logs', ['id' => 1, 'end' => '2026-07-10 10:00:00', 'legacy_end_local' => '2026-07-10 11:00:00']);
        $this->assertDatabaseHas('schedule_time_logs', ['id' => 2, 'end' => '2026-01-10 10:00:00', 'legacy_end_local' => '2026-01-10 10:00:00']);
        $this->assertDatabaseHas('schedule_time_logs', ['id' => 3, 'end' => '2026-07-10 09:30:00', 'legacy_end_local' => null]);
        $this->assertDatabaseHas('schedule_time_logs', ['id' => 4, 'end' => null, 'legacy_end_local' => null]);
        $this->assertDatabaseHas('schedule_time_logs', ['id' => 5, 'end' => '2026-07-10 10:00:00', 'legacy_end_local' => null]);
        self::assertSame('2026-03-29 01:30:00', $normalizer->endUtc('2026-03-29 02:30:00'));
        self::assertSame('2026-10-25 02:30:00', $normalizer->endUtc('2026-10-25 02:30:00'));
    }
}
