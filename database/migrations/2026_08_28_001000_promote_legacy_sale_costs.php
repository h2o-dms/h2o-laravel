<?php

use App\Sales\LegacySaleChargeParser;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_extras') || ! Schema::hasColumn('sales_extras', 'sale_costs')
            || ! Schema::hasTable('sale_charges')) {
            return;
        }

        $vatTypes = DB::table('vat_types')
            ->get(['id', 'dealer_id', 'rate'])
            ->keyBy(fn (object $vatType): string => $vatType->dealer_id.':'.$this->rateKey($vatType->rate));

        DB::table('sales_extras')
            ->join('sales', 'sales.id', '=', 'sales_extras.id')
            ->whereNotNull('sales_extras.sale_costs')
            ->whereNotIn('sales_extras.sale_costs', ['', '{}', '[]'])
            ->select(['sales_extras.id', 'sales_extras.sale_costs', 'sales.dealer_id'])
            ->orderBy('sales_extras.id')
            ->chunk(500, function ($rows) use ($vatTypes): void {
                foreach ($rows as $row) {
                    if (DB::table('sale_charges')->where('sale_id', $row->id)->exists()) {
                        continue;
                    }

                    $charges = (new LegacySaleChargeParser)->parse((string) $row->sale_costs);
                    $now = now('UTC');
                    $inserts = [];

                    foreach ($charges as $index => $charge) {
                        $net = round((float) $charge['amount'], 2);
                        $rate = round((float) $charge['vat_rate'], 2);
                        $vat = round($net * $rate / 100, 2);

                        $inserts[] = [
                            'sale_id' => (int) $row->id,
                            'dealer_id' => (int) $row->dealer_id,
                            'vat_type_id' => $vatTypes->get($row->dealer_id.':'.$this->rateKey($rate))?->id,
                            'description' => mb_substr($charge['description'], 0, 255),
                            'net_amount' => $net,
                            'vat_rate' => $rate,
                            'vat_amount' => $vat,
                            'gross_amount' => round($net + $vat, 2),
                            'sort_order' => $index,
                            'status' => 'active',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if ($inserts !== []) {
                        DB::table('sale_charges')->insert($inserts);
                    }
                }
            });
    }

    public function down(): void
    {
        // The source JSON remains available, but promoted financial rows may already be in use.
    }

    private function rateKey(mixed $rate): string
    {
        return number_format((float) $rate, 2, '.', '');
    }
};
