<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->renameColumn('date', 'document_date');
            $table->renameColumn('contact_id', 'supplier_id');
            $table->renameColumn('contact_name', 'supplier_name_snapshot');
            $table->renameColumn('reference', 'supplier_reference');
            $table->renameColumn('updated_date', 'legacy_updated_at');
            $table->renameColumn('total', 'net_total');
            $table->renameColumn('vat', 'vat_total');
        });

        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->date('document_date')->change();
            $table->string('status', 35)->default('posted')->after('type');
            $table->integer('credited_purchase_id')->nullable()->after('status');
            $table->text('supplier_address_snapshot')->nullable()->after('supplier_name_snapshot');
            $table->string('supplier_email_snapshot')->nullable()->after('supplier_address_snapshot');
            $table->string('supplier_phone_snapshot', 100)->nullable()->after('supplier_email_snapshot');
            $table->string('legacy_xero_reference')->nullable()->after('xero_id');
            $table->decimal('gross_total', 14, 2)->default(0)->after('vat_total');
            $table->timestamp('posted_at')->nullable()->after('gross_total');
            $table->integer('posted_by_user_id')->nullable()->after('posted_at');
            $table->timestamp('created_at')->nullable()->after('posted_by_user_id');
            $table->timestamp('updated_at')->nullable()->after('created_at');

            $table->index(
                ['dealer_id', 'document_date', 'type'],
                'parts_purchases_dealer_date_type_index',
            );
            $table->index(
                ['dealer_id', 'supplier_id', 'document_date'],
                'parts_purchases_dealer_supplier_date_index',
            );
            $table->foreign('credited_purchase_id', 'parts_purchases_credited_purchase_foreign')
                ->references('id')->on('parts_purchases')->nullOnDelete();
            $table->foreign('posted_by_user_id', 'parts_purchases_posted_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('parts_purchases_lines', function (Blueprint $table): void {
            $table->renameColumn('part_code', 'part_code_snapshot');
            $table->renameColumn('description', 'description_snapshot');
            $table->renameColumn('cost', 'unit_cost_net');
            $table->renameColumn('total', 'net_amount');
            $table->renameColumn('additional_description', 'additional_description_snapshot');
            $table->renameColumn('xero_code', 'xero_code_snapshot');
            $table->renameColumn('vat', 'vat_amount');
        });

        Schema::table('parts_purchases_lines', function (Blueprint $table): void {
            $table->decimal('qty', 12, 3)->change();
            $table->integer('credited_purchase_line_id')->nullable()->after('part_id');
            $table->string('bin_number_snapshot')->nullable()->after('additional_description_snapshot');
            $table->decimal('vat_rate', 5, 2)->default(0)->after('unit_cost_net');
            $table->decimal('gross_amount', 14, 2)->default(0)->after('vat_amount');
            $table->timestamp('created_at')->nullable()->after('gross_amount');
            $table->timestamp('updated_at')->nullable()->after('created_at');

            $table->index('purchase_id', 'parts_purchases_lines_purchase_id_index');
            $table->foreign('credited_purchase_line_id', 'parts_purchase_lines_credited_line_foreign')
                ->references('id')->on('parts_purchases_lines')->nullOnDelete();
        });

        $this->normalizeLegacyDocuments();

        DB::table('parts_purchases_lines')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('parts_purchases')
                    ->whereColumn('parts_purchases.id', 'parts_purchases_lines.purchase_id');
            })
            ->delete();

        Schema::table('parts_purchases_lines', function (Blueprint $table): void {
            $table->foreign('purchase_id', 'parts_purchases_lines_purchase_id_foreign')
                ->references('id')->on('parts_purchases')->cascadeOnDelete();
        });

        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->string('xero_id')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('parts_purchases_lines', function (Blueprint $table): void {
            $table->dropForeign('parts_purchases_lines_purchase_id_foreign');
            $table->dropForeign('parts_purchase_lines_credited_line_foreign');
            $table->dropIndex('parts_purchases_lines_purchase_id_index');
            $table->dropColumn([
                'credited_purchase_line_id',
                'bin_number_snapshot',
                'vat_rate',
                'gross_amount',
                'created_at',
                'updated_at',
            ]);
            $table->integer('qty')->change();
            $table->renameColumn('part_code_snapshot', 'part_code');
            $table->renameColumn('description_snapshot', 'description');
            $table->renameColumn('unit_cost_net', 'cost');
            $table->renameColumn('net_amount', 'total');
            $table->renameColumn('additional_description_snapshot', 'additional_description');
            $table->renameColumn('xero_code_snapshot', 'xero_code');
            $table->renameColumn('vat_amount', 'vat');
        });

        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->dropForeign('parts_purchases_credited_purchase_foreign');
            $table->dropForeign('parts_purchases_posted_by_foreign');
            $table->dropIndex('parts_purchases_dealer_date_type_index');
            $table->dropIndex('parts_purchases_dealer_supplier_date_index');
            $table->dropColumn([
                'status',
                'credited_purchase_id',
                'supplier_address_snapshot',
                'supplier_email_snapshot',
                'supplier_phone_snapshot',
                'legacy_xero_reference',
                'gross_total',
                'posted_at',
                'posted_by_user_id',
                'created_at',
                'updated_at',
            ]);
            $table->renameColumn('document_date', 'date');
            $table->renameColumn('supplier_id', 'contact_id');
            $table->renameColumn('supplier_name_snapshot', 'contact_name');
            $table->renameColumn('supplier_reference', 'reference');
            $table->renameColumn('legacy_updated_at', 'updated_date');
            $table->renameColumn('net_total', 'total');
            $table->renameColumn('vat_total', 'vat');
        });
    }

    private function normalizeLegacyDocuments(): void
    {
        DB::table('parts_purchases')->where('type', 'credit-note')->update(['type' => 'credit_note']);

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement(<<<'SQL'
UPDATE parts_purchases p
JOIN (
    SELECT purchase_id
    FROM parts_purchases_lines
    GROUP BY purchase_id
    HAVING MAX(qty) < 0 AND MAX(net_amount) < 0
) legacy_credit ON legacy_credit.purchase_id = p.id
SET p.type = 'credit_note'
WHERE p.type = 'invoice'
SQL);

            DB::statement(<<<'SQL'
UPDATE parts_purchases p
LEFT JOIN contacts c ON c.id = p.supplier_id
SET p.supplier_address_snapshot = c.address,
    p.supplier_email_snapshot = NULLIF(c.email, ''),
    p.supplier_phone_snapshot = NULLIF(COALESCE(NULLIF(c.phone_number, ''), c.mobile), ''),
    p.posted_at = COALESCE(p.legacy_updated_at, p.document_date),
    p.created_at = p.document_date,
    p.updated_at = COALESCE(p.legacy_updated_at, p.document_date)
SQL);

            DB::statement(<<<'SQL'
UPDATE parts_purchases_lines l
JOIN parts_purchases p ON p.id = l.purchase_id
LEFT JOIN parts_extras pe ON pe.id = l.part_id
SET l.qty = CASE WHEN p.type = 'credit_note' THEN ABS(l.qty) ELSE l.qty END,
    l.unit_cost_net = ABS(l.unit_cost_net),
    l.net_amount = CASE WHEN p.type = 'credit_note' THEN ABS(l.net_amount) ELSE l.net_amount END,
    l.vat_amount = CASE WHEN p.type = 'credit_note' THEN ABS(l.vat_amount) ELSE l.vat_amount END,
    l.vat_rate = CASE
        WHEN l.net_amount = 0 THEN 0
        ELSE ROUND(ABS(l.vat_amount / l.net_amount) * 100, 2)
    END,
    l.gross_amount = CASE
        WHEN p.type = 'credit_note' THEN ABS(l.net_amount) + ABS(l.vat_amount)
        ELSE l.net_amount + l.vat_amount
    END,
    l.bin_number_snapshot = pe.bin_number,
    l.created_at = p.document_date,
    l.updated_at = COALESCE(p.legacy_updated_at, p.document_date)
SQL);

            DB::statement(<<<'SQL'
UPDATE parts_purchases p
LEFT JOIN (
    SELECT purchase_id,
           COALESCE(SUM(net_amount), 0) AS net_total,
           COALESCE(SUM(vat_amount), 0) AS vat_total,
           COALESCE(SUM(gross_amount), 0) AS gross_total
    FROM parts_purchases_lines
    GROUP BY purchase_id
) totals ON totals.purchase_id = p.id
SET p.net_total = COALESCE(totals.net_total, 0),
    p.vat_total = COALESCE(totals.vat_total, 0),
    p.gross_total = COALESCE(totals.gross_total, 0)
SQL);

            DB::statement(<<<'SQL'
UPDATE parts_purchases
SET legacy_xero_reference = xero_id,
    xero_id = NULL
WHERE xero_id IS NOT NULL
  AND (
      xero_id = ''
      OR xero_id = '200'
      OR xero_id = '00000000-0000-0000-0000-000000000000'
      OR xero_id NOT REGEXP '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$'
  )
SQL);

            return;
        }

        DB::table('parts_purchases')->update([
            'posted_at' => DB::raw('COALESCE(legacy_updated_at, document_date)'),
            'created_at' => DB::raw('document_date'),
            'updated_at' => DB::raw('COALESCE(legacy_updated_at, document_date)'),
        ]);
    }
};
