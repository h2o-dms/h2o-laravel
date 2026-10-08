<?php

use App\Parts\Sales\LegacyPartSaleDates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->dropForeign('parts_sales_lines_part_id_foreign');
            $table->dropForeign('parts_sales_lines_sale_id_foreign');
        });
        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->dropForeign('parts_sales_contact_id_foreign');
            $table->dropForeign('parts_sales_dealer_id_foreign');
        });

        $invalidSaleIds = DB::table('parts_sales')->whereNull('dealer_id')->pluck('id');

        if ($invalidSaleIds->isNotEmpty()) {
            DB::table('parts_sales_lines')->whereIn('sale_id', $invalidSaleIds)->delete();
            DB::table('parts_sales')->whereIn('id', $invalidSaleIds)->delete();
        }

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->renameColumn('date', 'document_date');
            $table->renameColumn('total', 'legacy_header_total');
            $table->renameColumn('vat', 'legacy_header_vat');
            $table->renameColumn('contact_id', 'customer_id');
            $table->renameColumn('contact_name', 'customer_name_snapshot');
            $table->renameColumn('xero_id', 'legacy_document_number');
            $table->renameColumn('xero_code', 'xero_id');
        });

        app(LegacyPartSaleDates::class)->normalize();

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->date('document_date')->nullable()->change();
            $table->integer('dealer_id')->nullable(false)->change();
            $table->integer('customer_id')->nullable()->change();
            $table->string('document_type', 35)->default('invoice')->after('id');
            $table->string('status', 35)->default('posted')->after('document_type');
            $table->unsignedBigInteger('number')->nullable()->after('status');
            $table->integer('credited_sale_id')->nullable()->after('number');
            $table->text('customer_address_snapshot')->nullable()->after('customer_name_snapshot');
            $table->string('customer_email_snapshot')->nullable()->after('customer_address_snapshot');
            $table->string('customer_phone_snapshot', 100)->nullable()->after('customer_email_snapshot');
            $table->string('legacy_xero_reference')->nullable()->after('xero_id');
            $table->decimal('net_total', 14, 2)->default(0)->after('legacy_header_vat');
            $table->decimal('vat_total', 14, 2)->default(0)->after('net_total');
            $table->decimal('gross_total', 14, 2)->default(0)->after('vat_total');
            $table->timestamp('posted_at')->nullable()->after('gross_total');
            $table->integer('posted_by_user_id')->nullable()->after('posted_at');
            $table->timestamp('created_at')->nullable()->after('posted_by_user_id');
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });

        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->renameColumn('sale_id', 'part_sale_id');
            $table->renameColumn('qty', 'quantity');
            $table->renameColumn('price', 'unit_price_net');
            $table->renameColumn('vat', 'legacy_vat_value');
            $table->renameColumn('total', 'legacy_net_amount');
            $table->renameColumn('description', 'description_snapshot');
            $table->renameColumn('part_code', 'part_code_snapshot');
            $table->renameColumn('discount', 'discount_rate');
            $table->renameColumn('additional_description', 'additional_description_snapshot');
            $table->renameColumn('xero_c_code', 'xero_code_snapshot');
        });

        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->decimal('quantity', 12, 3)->change();
            $table->decimal('unit_price_net', 14, 2)->change();
            $table->decimal('legacy_vat_value', 14, 2)->change();
            $table->decimal('legacy_net_amount', 14, 2)->change();
            $table->decimal('discount_rate', 5, 2)->change();
            $table->string('additional_description_snapshot', 1000)->nullable()->change();
            $table->integer('credited_part_sale_line_id')->nullable()->after('part_id');
            $table->decimal('unit_price_after_discount_net', 14, 2)->default(0)->after('unit_price_net');
            $table->decimal('discount_amount', 14, 2)->default(0)->after('discount_rate');
            $table->decimal('vat_rate', 5, 2)->default(0)->after('discount_amount');
            $table->decimal('net_amount', 14, 2)->default(0)->after('vat_rate');
            $table->decimal('vat_amount', 14, 2)->default(0)->after('net_amount');
            $table->decimal('gross_amount', 14, 2)->default(0)->after('vat_amount');
            $table->decimal('unit_cost_net_snapshot', 14, 2)->nullable()->after('gross_amount');
            $table->timestamp('created_at')->nullable()->after('unit_cost_net_snapshot');
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });

        $this->normalizeDocuments();

        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->string('family', 50);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();
            $table->unique(['dealer_id', 'family']);
            $table->foreign('dealer_id')->references('id')->on('dealers')->cascadeOnDelete();
        });

        $this->seedDocumentSequences();

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->dropColumn('is_quote');
            $table->unique(
                ['dealer_id', 'document_type', 'number'],
                'parts_sales_dealer_type_number_unique',
            );
            $table->index(
                ['dealer_id', 'document_date', 'document_type'],
                'parts_sales_dealer_date_type_index',
            );
            $table->foreign('dealer_id', 'parts_sales_dealer_id_foreign')
                ->references('id')->on('dealers')->restrictOnDelete();
            $table->foreign('customer_id', 'parts_sales_customer_id_foreign')
                ->references('id')->on('contacts')->nullOnDelete();
            $table->foreign('credited_sale_id', 'parts_sales_credited_sale_id_foreign')
                ->references('id')->on('parts_sales')->nullOnDelete();
            $table->foreign('posted_by_user_id', 'parts_sales_posted_by_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->index('part_sale_id', 'parts_sales_lines_part_sale_id_index');
            $table->foreign('part_sale_id', 'parts_sales_lines_part_sale_id_foreign')
                ->references('id')->on('parts_sales')->cascadeOnDelete();
            $table->foreign('part_id', 'parts_sales_lines_part_id_foreign')
                ->references('id')->on('parts')->restrictOnDelete();
            $table->foreign('credited_part_sale_line_id', 'parts_sales_lines_credited_line_foreign')
                ->references('id')->on('parts_sales_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->dropForeign('parts_sales_lines_part_sale_id_foreign');
            $table->dropForeign('parts_sales_lines_part_id_foreign');
            $table->dropForeign('parts_sales_lines_credited_line_foreign');
            $table->dropIndex('parts_sales_lines_part_sale_id_index');
        });
        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->dropForeign('parts_sales_dealer_id_foreign');
            $table->dropForeign('parts_sales_customer_id_foreign');
            $table->dropForeign('parts_sales_credited_sale_id_foreign');
            $table->dropForeign('parts_sales_posted_by_user_id_foreign');
            $table->dropUnique('parts_sales_dealer_type_number_unique');
            $table->dropIndex('parts_sales_dealer_date_type_index');
            $table->boolean('is_quote')->default(false)->after('xero_tracking');
        });

        DB::table('parts_sales')
            ->where('document_type', 'quote')
            ->update(['is_quote' => true]);

        Schema::dropIfExists('document_sequences');

        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->dropColumn([
                'credited_part_sale_line_id',
                'unit_price_after_discount_net',
                'discount_amount',
                'vat_rate',
                'net_amount',
                'vat_amount',
                'gross_amount',
                'unit_cost_net_snapshot',
                'created_at',
                'updated_at',
            ]);
            $table->decimal('quantity', 10, 2)->change();
            $table->decimal('unit_price_net', 10, 2)->change();
            $table->decimal('legacy_vat_value', 10, 2)->change();
            $table->decimal('legacy_net_amount', 10, 2)->change();
            $table->decimal('discount_rate', 10, 2)->change();
            $table->string('additional_description_snapshot', 100)->nullable()->change();
            $table->renameColumn('part_sale_id', 'sale_id');
            $table->renameColumn('quantity', 'qty');
            $table->renameColumn('unit_price_net', 'price');
            $table->renameColumn('legacy_vat_value', 'vat');
            $table->renameColumn('legacy_net_amount', 'total');
            $table->renameColumn('description_snapshot', 'description');
            $table->renameColumn('part_code_snapshot', 'part_code');
            $table->renameColumn('discount_rate', 'discount');
            $table->renameColumn('additional_description_snapshot', 'additional_description');
            $table->renameColumn('xero_code_snapshot', 'xero_c_code');
        });

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->dropColumn([
                'document_type',
                'status',
                'number',
                'credited_sale_id',
                'customer_address_snapshot',
                'customer_email_snapshot',
                'customer_phone_snapshot',
                'legacy_xero_reference',
                'net_total',
                'vat_total',
                'gross_total',
                'posted_at',
                'posted_by_user_id',
                'created_at',
                'updated_at',
            ]);
            $table->dateTime('document_date')->nullable()->change();
            $table->integer('dealer_id')->nullable()->change();
            $table->renameColumn('document_date', 'date');
            $table->renameColumn('legacy_header_total', 'total');
            $table->renameColumn('legacy_header_vat', 'vat');
            $table->renameColumn('customer_id', 'contact_id');
            $table->renameColumn('customer_name_snapshot', 'contact_name');
            $table->renameColumn('xero_id', 'xero_code');
        });

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->renameColumn('legacy_document_number', 'xero_id');
        });

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->foreign('contact_id', 'parts_sales_contact_id_foreign')
                ->references('id')->on('contacts')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('dealer_id', 'parts_sales_dealer_id_foreign')
                ->references('id')->on('dealers')->restrictOnDelete()->cascadeOnUpdate();
        });
        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->foreign('part_id', 'parts_sales_lines_part_id_foreign')
                ->references('id')->on('parts')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('sale_id', 'parts_sales_lines_sale_id_foreign')
                ->references('id')->on('parts_sales')->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    private function normalizeDocuments(): void
    {
        DB::table('parts_sales')->update([
            'document_type' => DB::raw("CASE WHEN reference LIKE 'Credit note for%' THEN 'credit_note' WHEN is_quote = 1 THEN 'quote' ELSE 'invoice' END"),
            'status' => DB::raw("CASE WHEN is_quote = 1 THEN 'draft' ELSE 'posted' END"),
            'posted_at' => DB::raw('CASE WHEN is_quote = 1 THEN NULL ELSE document_date END'),
            'created_at' => DB::raw('document_date'),
            'updated_at' => DB::raw('document_date'),
        ]);

        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
UPDATE parts_sales s
LEFT JOIN contacts c ON c.id = s.customer_id
SET s.customer_address_snapshot = c.address,
    s.customer_email_snapshot = NULLIF(c.email, ''),
    s.customer_phone_snapshot = NULLIF(COALESCE(NULLIF(c.phone_number, ''), c.mobile), ''),
    s.number = CASE
        WHEN s.legacy_document_number REGEXP '^(INV|CN)-[0-9]+$'
        THEN CAST(SUBSTRING_INDEX(s.legacy_document_number, '-', -1) AS UNSIGNED)
        ELSE NULL
    END,
    s.legacy_xero_reference = CASE
        WHEN s.xero_id IS NOT NULL AND s.xero_id <> ''
         AND s.xero_id NOT REGEXP '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$'
        THEN s.xero_id ELSE NULL END,
    s.xero_id = CASE
        WHEN s.xero_id REGEXP '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$'
        THEN s.xero_id ELSE NULL END
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_sales credit
JOIN parts_sales source
  ON source.dealer_id = credit.dealer_id
 AND source.legacy_document_number = TRIM(SUBSTRING(credit.reference, LENGTH('Credit note for ') + 1))
SET credit.credited_sale_id = source.id
WHERE credit.document_type = 'credit_note'
  AND TRIM(SUBSTRING(credit.reference, LENGTH('Credit note for ') + 1)) <> ''
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_sales_lines l
JOIN parts_sales s ON s.id = l.part_sale_id
LEFT JOIN parts_extras pe ON pe.id = l.part_id
SET l.quantity = ABS(l.quantity),
    l.unit_price_net = ABS(l.unit_price_net),
    l.discount_rate = LEAST(100, GREATEST(0, ABS(l.discount_rate))),
    l.legacy_net_amount = CASE WHEN s.document_type = 'credit_note' THEN ABS(l.legacy_net_amount) ELSE l.legacy_net_amount END,
    l.unit_price_after_discount_net = CASE
        WHEN ABS(l.quantity) = 0 THEN 0
        ELSE ROUND((CASE WHEN s.document_type = 'credit_note' THEN ABS(l.legacy_net_amount) ELSE l.legacy_net_amount END) / ABS(l.quantity), 2)
    END,
    l.discount_amount = ROUND((ABS(l.unit_price_net) * ABS(l.quantity)) - (CASE WHEN s.document_type = 'credit_note' THEN ABS(l.legacy_net_amount) ELSE l.legacy_net_amount END), 2),
    l.unit_cost_net_snapshot = pe.cost_price,
    l.created_at = s.document_date,
    l.updated_at = s.document_date
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_sales_lines l
LEFT JOIN parts_extras pe ON pe.id = l.part_id
SET l.vat_rate = CASE
    WHEN ABS(l.legacy_net_amount) < 0.005 THEN COALESCE(pe.retail_vat, 0)
    WHEN ABS((ABS(l.legacy_vat_value) / ABS(l.legacy_net_amount)) * 100) <= 1 THEN 0
    WHEN ABS(((ABS(l.legacy_vat_value) / ABS(l.legacy_net_amount)) * 100) - 13.5) <= 1 THEN 13.5
    WHEN ABS(((ABS(l.legacy_vat_value) / ABS(l.legacy_net_amount)) * 100) - 23) <= 1.5 THEN 23
    WHEN (ABS(l.legacy_vat_value) / ABS(l.legacy_net_amount)) * 100 BETWEEN 1 AND 30
        THEN ROUND((ABS(l.legacy_vat_value) / ABS(l.legacy_net_amount)) * 100, 2)
    ELSE COALESCE(pe.retail_vat, 23)
END
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_sales_lines
SET net_amount = legacy_net_amount,
    vat_amount = ROUND(legacy_net_amount * vat_rate / 100, 2),
    gross_amount = legacy_net_amount + ROUND(legacy_net_amount * vat_rate / 100, 2)
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_sales_lines credit_line
JOIN parts_sales credit ON credit.id = credit_line.part_sale_id
JOIN parts_sales_lines source_line
  ON source_line.part_sale_id = credit.credited_sale_id
 AND source_line.part_id = credit_line.part_id
 AND ABS(source_line.unit_price_net - credit_line.unit_price_net) < 0.01
 AND COALESCE(source_line.additional_description_snapshot, '') = COALESCE(credit_line.additional_description_snapshot, '')
SET credit_line.credited_part_sale_line_id = source_line.id
WHERE credit.document_type = 'credit_note'
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_sales_lines credit_line
JOIN parts_sales credit ON credit.id = credit_line.part_sale_id
JOIN (
    SELECT part_sale_id, part_id, MIN(id) source_line_id
    FROM parts_sales_lines
    GROUP BY part_sale_id, part_id
    HAVING COUNT(*) = 1
) unique_source
  ON unique_source.part_sale_id = credit.credited_sale_id
 AND unique_source.part_id = credit_line.part_id
JOIN parts_sales_lines source_line ON source_line.id = unique_source.source_line_id
SET credit_line.credited_part_sale_line_id = source_line.id
WHERE credit.document_type = 'credit_note'
  AND credit_line.credited_part_sale_line_id IS NULL
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_sales_lines credit_line
JOIN parts_sales_lines source_line ON source_line.id = credit_line.credited_part_sale_line_id
SET credit_line.unit_price_net = source_line.unit_price_net,
    credit_line.unit_price_after_discount_net = source_line.unit_price_after_discount_net,
    credit_line.discount_rate = source_line.discount_rate,
    credit_line.discount_amount = ROUND((source_line.unit_price_net - source_line.unit_price_after_discount_net) * credit_line.quantity, 2),
    credit_line.vat_rate = source_line.vat_rate,
    credit_line.net_amount = ROUND(source_line.unit_price_after_discount_net * credit_line.quantity, 2),
    credit_line.vat_amount = ROUND(source_line.unit_price_after_discount_net * credit_line.quantity * source_line.vat_rate / 100, 2),
    credit_line.gross_amount = ROUND(source_line.unit_price_after_discount_net * credit_line.quantity * (1 + source_line.vat_rate / 100), 2),
    credit_line.unit_cost_net_snapshot = source_line.unit_cost_net_snapshot
SQL);

        DB::statement(<<<'SQL'
UPDATE parts_sales s
LEFT JOIN (
    SELECT part_sale_id,
           COALESCE(SUM(net_amount), 0) net_total,
           COALESCE(SUM(vat_amount), 0) vat_total,
           COALESCE(SUM(gross_amount), 0) gross_total
    FROM parts_sales_lines
    GROUP BY part_sale_id
) totals ON totals.part_sale_id = s.id
SET s.net_total = COALESCE(totals.net_total, 0),
    s.vat_total = COALESCE(totals.vat_total, 0),
    s.gross_total = COALESCE(totals.gross_total, 0)
SQL);
    }

    private function seedDocumentSequences(): void
    {
        $families = [
            'invoice' => 'invoice',
            'credit_note' => 'credit_note',
            'quote' => 'quote',
        ];

        foreach ($families as $documentType => $family) {
            DB::table('parts_sales')
                ->where('document_type', $documentType)
                ->whereNotNull('number')
                ->selectRaw('dealer_id, MAX(number) AS max_number')
                ->groupBy('dealer_id')
                ->get()
                ->each(function (object $row) use ($family): void {
                    $this->seedSequence((int) $row->dealer_id, $family, (int) $row->max_number);
                });
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->seedLegacyDocumentPattern('sales', 'xero_id', 'invoice', 'INV');
        $this->seedLegacyDocumentPattern('job_cards', 'xero_id', 'invoice', 'INV');
        $this->seedLegacyDocumentPattern('sales', 'xero_id', 'credit_note', 'CN');
        $this->seedLegacyDocumentPattern('job_cards', 'xero_id', 'credit_note', 'CN');

        if (Schema::hasTable('quotes')) {
            DB::table('quotes')
                ->whereNotNull('dealer_id')
                ->where('number', '>', 0)
                ->selectRaw('dealer_id, MAX(number) AS max_number')
                ->groupBy('dealer_id')
                ->get()
                ->each(function (object $row): void {
                    $this->seedSequence((int) $row->dealer_id, 'quote', (int) $row->max_number);
                });
        }
    }

    private function seedLegacyDocumentPattern(
        string $table,
        string $column,
        string $family,
        string $prefix,
    ): void {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        DB::table($table)
            ->whereNotNull('dealer_id')
            ->where($column, 'regexp', "^{$prefix}-[0-9]+$")
            ->selectRaw("dealer_id, MAX(CAST(SUBSTRING_INDEX(`{$column}`, '-', -1) AS UNSIGNED)) AS max_number")
            ->groupBy('dealer_id')
            ->get()
            ->each(function (object $row) use ($family): void {
                $this->seedSequence((int) $row->dealer_id, $family, (int) $row->max_number);
            });
    }

    private function seedSequence(int $dealerId, string $family, int $maximum): void
    {
        if ($dealerId <= 0) {
            return;
        }

        $existing = DB::table('document_sequences')
            ->where('dealer_id', $dealerId)
            ->where('family', $family)
            ->value('next_number');

        DB::table('document_sequences')->updateOrInsert(
            ['dealer_id' => $dealerId, 'family' => $family],
            [
                'next_number' => max((int) $existing, $maximum + 1),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }
};
