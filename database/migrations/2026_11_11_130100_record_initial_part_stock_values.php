<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('part_stock_values')->insertUsing(
            ['dealer_id', 'part_id', 'recorded_at', 'stock_value'],
            DB::table('dealers')
                ->leftJoin('parts', fn (JoinClause $join) => $join->on('parts.dealer_id', '=', 'dealers.id')->where('parts.status', 'active'))
                ->leftJoin('parts_extras', 'parts_extras.id', '=', 'parts.id')
                ->selectRaw('dealers.id, parts.id, ?, COALESCE(parts.stock * parts_extras.cost_price, 0)', [now('UTC')]),
        );
    }

    public function down(): void {}
};
