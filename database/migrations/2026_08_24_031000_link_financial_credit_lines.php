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

        DB::statement(<<<'SQL'
UPDATE overheads_transactions_lines line
JOIN overheads_transactions transaction ON transaction.id = line.transaction_id
JOIN vat_types vat
  ON vat.dealer_id = transaction.dealer_id
 AND vat.type = 'overheads'
 AND ABS(vat.rate - line.vat_rate) < 0.001
SET line.vat_type_id = vat.id
WHERE line.vat_type_id IS NULL
SQL);

        $this->link('part_sale_line', 'parts_sales_lines', 'credited_part_sale_line_id');
        $this->link('part_purchase_line', 'parts_purchases_lines', 'credited_purchase_line_id');
        $this->link('overhead_line', 'overheads_transactions_lines', 'credited_transaction_line_id');
    }

    public function down(): void
    {
        // Snapshot links are additive and safe to retain when rolling back application code.
    }

    private function link(string $sourceType, string $sourceTable, string $creditedColumn): void
    {
        DB::statement(<<<SQL
UPDATE financial_document_lines credit_line
JOIN {$sourceTable} source_line
  ON credit_line.source_line_type = '{$sourceType}'
 AND credit_line.source_line_id = source_line.id
JOIN financial_document_lines original_line
  ON original_line.source_line_type = '{$sourceType}'
 AND original_line.source_line_id = source_line.{$creditedColumn}
SET credit_line.credited_line_id = original_line.id
WHERE source_line.{$creditedColumn} IS NOT NULL
  AND credit_line.credited_line_id IS NULL
SQL);
    }
};
