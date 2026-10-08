<?php

namespace Tests\Feature;

use App\Parts\Sales\LegacyPartSaleDates;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyPartSaleDatesTest extends TestCase
{
    public function test_import_keeps_counter_sales_in_their_dublin_accounting_month(): void
    {
        config(['h2o.display_timezone' => 'Europe/Dublin']);
        Schema::create('parts_sales', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('document_date')->nullable();
            $table->decimal('amount', 14, 2);
        });
        foreach ([
            ['2026-08-31 22:59:59', 196710.21],
            ['2026-08-31 23:00:00', 1107.43],
            ['2026-01-31 23:00:00', 10],
            ['2026-03-31 23:00:00', 20],
            ['2026-10-31 23:00:00', 30],
            [null, 40],
        ] as [$timestamp, $amount]) {
            DB::table('parts_sales')->insert(['document_date' => $timestamp, 'amount' => $amount]);
        }

        app(LegacyPartSaleDates::class)->normalize();
        Schema::table('parts_sales', fn (Blueprint $table) => $table->date('document_date')->nullable()->change());

        self::assertSame(196710.21, (float) DB::table('parts_sales')->whereBetween('document_date', ['2026-08-01', '2026-08-31'])->sum('amount'));
        self::assertSame(1107.43, (float) DB::table('parts_sales')->whereBetween('document_date', ['2026-09-01', '2026-09-30'])->sum('amount'));
        $this->assertDatabaseHas('parts_sales', ['id' => 3, 'document_date' => '2026-01-31', 'amount' => 10]);
        $this->assertDatabaseHas('parts_sales', ['id' => 4, 'document_date' => '2026-04-01', 'amount' => 20]);
        $this->assertDatabaseHas('parts_sales', ['id' => 5, 'document_date' => '2026-10-31', 'amount' => 30]);
        $this->assertDatabaseHas('parts_sales', ['id' => 6, 'document_date' => null, 'amount' => 40]);
    }
}
