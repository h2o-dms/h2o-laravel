<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        foreach ([
            'purchases' => 'purchase_vat_type_id',
            'sales' => 'sales_vat_type_id',
            'overheads' => 'overhead_vat_type_id',
            'transactions' => 'overhead_vat_type_id',
        ] as $type => $column) {
            DB::statement(<<<SQL
UPDATE costs cost
JOIN vat_types vat
  ON vat.id = cost.vat_type_id
 AND vat.dealer_id = cost.dealer_id
SET cost.{$column} = vat.id
WHERE vat.type = ?
SQL, [$type]);
        }

        DB::statement(<<<'SQL'
UPDATE applied_costs applied
JOIN costs cost ON cost.id = applied.cost_id
JOIN vat_types vat ON vat.id = cost.purchase_vat_type_id
SET applied.vat_type_id = vat.id
WHERE applied.vat_type_id IS NULL
  AND ROUND(applied.vat_rate, 2) = ROUND(vat.rate, 2)
SQL);
    }

    public function down(): void
    {
        DB::table('applied_costs')->update(['vat_type_id' => null]);
        DB::table('costs')->update([
            'purchase_vat_type_id' => null,
            'sales_vat_type_id' => null,
            'overhead_vat_type_id' => null,
        ]);
    }
};
