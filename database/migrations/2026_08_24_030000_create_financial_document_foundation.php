<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_documents', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->string('family', 50);
            $table->string('direction', 20);
            $table->string('document_type', 35);
            $table->unsignedBigInteger('number');
            $table->string('status', 35)->default('posted');
            $table->date('document_date');
            $table->integer('counterparty_id')->nullable();
            $table->string('counterparty_name_snapshot');
            $table->json('counterparty_address_snapshot')->nullable();
            $table->string('counterparty_email_snapshot')->nullable();
            $table->string('counterparty_phone_snapshot')->nullable();
            $table->string('reference')->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->decimal('net_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->foreignId('credited_document_id')->nullable();
            $table->string('source_type', 50);
            $table->unsignedBigInteger('source_id');
            $table->string('xero_id')->nullable();
            $table->string('xero_sync_status', 35)->default('not_synced');
            $table->text('xero_sync_error')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->integer('posted_by_user_id')->nullable();
            $table->timestamps();

            $table->unique(['dealer_id', 'family', 'number'], 'financial_documents_dealer_family_number_unique');
            $table->unique(['source_type', 'source_id'], 'financial_documents_source_unique');
            $table->index(['dealer_id', 'document_date', 'direction'], 'financial_documents_dealer_date_direction_index');
            $table->foreign('dealer_id')->references('id')->on('dealers')->restrictOnDelete();
            $table->foreign('counterparty_id')->references('id')->on('contacts')->nullOnDelete();
            $table->foreign('credited_document_id')->references('id')->on('financial_documents')->nullOnDelete();
            $table->foreign('posted_by_user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('financial_document_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('financial_document_id');
            $table->string('source_line_type', 50);
            $table->unsignedBigInteger('source_line_id');
            $table->foreignId('credited_line_id')->nullable();
            $table->integer('catalogue_item_id')->nullable();
            $table->string('catalogue_item_type', 50)->nullable();
            $table->string('code_snapshot')->nullable();
            $table->string('description_snapshot', 2000);
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_amount_net', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->string('xero_code_snapshot')->nullable();
            $table->timestamps();

            $table->unique(['source_line_type', 'source_line_id'], 'financial_document_lines_source_unique');
            $table->foreign('financial_document_id')->references('id')->on('financial_documents')->cascadeOnDelete();
            $table->foreign('credited_line_id')->references('id')->on('financial_document_lines')->nullOnDelete();
        });

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->foreignId('financial_document_id')->nullable()->after('id');
            $table->unique('financial_document_id', 'parts_sales_financial_document_unique');
            $table->foreign('financial_document_id')->references('id')->on('financial_documents')->nullOnDelete();
        });

        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->foreignId('financial_document_id')->nullable()->after('id');
            $table->unsignedBigInteger('number')->nullable()->after('type');
            $table->unique('financial_document_id', 'parts_purchases_financial_document_unique');
            $table->unique(['dealer_id', 'type', 'number'], 'parts_purchases_dealer_type_number_unique');
            $table->foreign('financial_document_id')->references('id')->on('financial_documents')->nullOnDelete();
        });

        Schema::table('overheads_transactions', function (Blueprint $table): void {
            $table->foreignId('financial_document_id')->nullable()->after('id');
            $table->string('document_type', 35)->default('invoice')->after('financial_document_id');
            $table->unsignedBigInteger('number')->nullable()->after('document_type');
            $table->integer('credited_transaction_id')->nullable()->after('number');
            $table->string('status', 35)->default('posted')->after('reference');
            $table->json('contact_address_snapshot')->nullable()->after('contact_name');
            $table->string('contact_email_snapshot')->nullable()->after('contact_address_snapshot');
            $table->string('contact_phone_snapshot')->nullable()->after('contact_email_snapshot');
            $table->decimal('net_total', 14, 2)->default(0)->after('xero_tracking');
            $table->decimal('vat_total', 14, 2)->default(0)->after('net_total');
            $table->decimal('gross_total', 14, 2)->default(0)->after('vat_total');
            $table->string('xero_sync_status', 35)->default('not_synced')->after('gross_total');
            $table->text('xero_sync_error')->nullable()->after('xero_sync_status');
            $table->timestamp('posted_at')->nullable()->after('xero_sync_error');
            $table->integer('posted_by_user_id')->nullable()->after('posted_at');
            $table->timestamps();

            $table->unique('financial_document_id', 'overheads_transactions_financial_document_unique');
            $table->unique(['dealer_id', 'document_type', 'number'], 'overheads_transactions_dealer_type_number_unique');
            $table->foreign('financial_document_id')->references('id')->on('financial_documents')->nullOnDelete();
            $table->foreign('credited_transaction_id')->references('id')->on('overheads_transactions')->nullOnDelete();
            $table->foreign('posted_by_user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('overheads_transactions_lines', function (Blueprint $table): void {
            $table->decimal('qty', 12, 3)->change();
            $table->integer('credited_transaction_line_id')->nullable()->after('transaction_id');
            $table->integer('vat_type_id')->nullable()->after('vat_rate');
            $table->decimal('net_amount', 14, 2)->default(0)->after('total');
            $table->decimal('vat_amount', 14, 2)->default(0)->after('net_amount');
            $table->decimal('gross_amount', 14, 2)->default(0)->after('vat_amount');
            $table->timestamps();

            $table->foreign('credited_transaction_line_id', 'overheads_lines_credited_line_foreign')
                ->references('id')->on('overheads_transactions_lines')->nullOnDelete();
            $table->foreign('vat_type_id', 'overheads_lines_vat_type_foreign')
                ->references('id')->on('vat_types')->nullOnDelete();
        });

        Schema::table('overheads_transactions_documents', function (Blueprint $table): void {
            $table->string('storage_disk', 50)->nullable()->after('file');
            $table->string('storage_path')->nullable()->after('storage_disk');
            $table->timestamps();
            $table->foreign('created_by_id', 'overheads_documents_created_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });

        $this->normalizeOverheads();
        $this->backfillFinancialDocuments();
    }

    public function down(): void
    {
        Schema::table('overheads_transactions_documents', function (Blueprint $table): void {
            $table->dropForeign('overheads_documents_created_by_foreign');
            $table->dropColumn(['storage_disk', 'storage_path', 'created_at', 'updated_at']);
        });

        Schema::table('overheads_transactions_lines', function (Blueprint $table): void {
            $table->dropForeign('overheads_lines_credited_line_foreign');
            $table->dropForeign('overheads_lines_vat_type_foreign');
            $table->dropColumn([
                'credited_transaction_line_id', 'vat_type_id', 'net_amount', 'vat_amount',
                'gross_amount', 'created_at', 'updated_at',
            ]);
            $table->integer('qty')->default(1)->change();
        });

        Schema::table('overheads_transactions', function (Blueprint $table): void {
            $table->dropForeign(['financial_document_id']);
            $table->dropForeign(['credited_transaction_id']);
            $table->dropForeign(['posted_by_user_id']);
            $table->dropUnique('overheads_transactions_financial_document_unique');
            $table->dropUnique('overheads_transactions_dealer_type_number_unique');
            $table->dropColumn([
                'financial_document_id', 'document_type', 'number', 'credited_transaction_id', 'status',
                'contact_address_snapshot', 'contact_email_snapshot', 'contact_phone_snapshot',
                'net_total', 'vat_total', 'gross_total', 'xero_sync_status', 'xero_sync_error',
                'posted_at', 'posted_by_user_id', 'created_at', 'updated_at',
            ]);
        });

        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->dropForeign(['financial_document_id']);
            $table->dropUnique('parts_purchases_financial_document_unique');
            $table->dropUnique('parts_purchases_dealer_type_number_unique');
            $table->dropColumn(['financial_document_id', 'number']);
        });

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->dropForeign(['financial_document_id']);
            $table->dropUnique('parts_sales_financial_document_unique');
            $table->dropColumn('financial_document_id');
        });

        Schema::dropIfExists('financial_document_lines');
        Schema::dropIfExists('financial_documents');
    }

    private function normalizeOverheads(): void
    {
        DB::table('overheads_transactions_lines')->update([
            'net_amount' => DB::raw('ABS(total)'),
            'vat_amount' => DB::raw('ROUND(ABS(total) * ABS(vat_rate) / 100, 2)'),
            'gross_amount' => DB::raw('ABS(total) + ROUND(ABS(total) * ABS(vat_rate) / 100, 2)'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('overheads_transactions')->update([
            'status' => 'posted',
            'posted_at' => DB::raw('date'),
            'created_at' => DB::raw('date'),
            'updated_at' => DB::raw('COALESCE(update_date, date)'),
            'xero_sync_status' => DB::raw("CASE WHEN xero_id IS NULL OR xero_id = '' THEN 'not_synced' ELSE 'synced' END"),
        ]);

        DB::table('overheads_transactions as transaction')
            ->leftJoinSub(
                DB::table('overheads_transactions_lines')
                    ->selectRaw('transaction_id, SUM(net_amount) net_total, SUM(vat_amount) vat_total, SUM(gross_amount) gross_total')
                    ->groupBy('transaction_id'),
                'totals',
                'totals.transaction_id',
                '=',
                'transaction.id',
            )
            ->update([
                'transaction.net_total' => DB::raw('COALESCE(totals.net_total, 0)'),
                'transaction.vat_total' => DB::raw('COALESCE(totals.vat_total, 0)'),
                'transaction.gross_total' => DB::raw('COALESCE(totals.gross_total, 0)'),
            ]);

        DB::table('overheads_transactions_documents')->update([
            'created_at' => DB::raw('created'),
            'updated_at' => DB::raw('created'),
        ]);
    }

    private function backfillFinancialDocuments(): void
    {
        $this->backfillPartSales();
        $this->backfillSupplierDocuments();
    }

    private function backfillPartSales(): void
    {
        DB::table('parts_sales')
            ->orderByRaw("CASE WHEN document_type = 'credit_note' THEN 1 ELSE 0 END")
            ->orderBy('document_date')
            ->orderBy('id')
            ->get()
            ->each(function (object $source): void {
                $family = match ($source->document_type) {
                    'credit_note' => 'credit_note',
                    'quote' => 'quote',
                    default => 'invoice',
                };
                $number = $source->number ?: $this->nextNumber((int) $source->dealer_id, $family);
                $creditedDocumentId = $source->credited_sale_id
                    ? DB::table('parts_sales')->where('id', $source->credited_sale_id)->value('financial_document_id')
                    : null;

                $documentId = $this->insertDocument(
                    source: $source,
                    sourceType: 'part_sale',
                    family: $family,
                    direction: 'receivable',
                    documentType: $source->document_type,
                    number: (int) $number,
                    contactId: $source->customer_id,
                    name: $source->customer_name_snapshot,
                    address: $source->customer_address_snapshot,
                    email: $source->customer_email_snapshot,
                    phone: $source->customer_phone_snapshot,
                    reference: $source->reference,
                    creditedDocumentId: $creditedDocumentId,
                );

                DB::table('parts_sales')->where('id', $source->id)->update([
                    'financial_document_id' => $documentId,
                    'number' => $number,
                ]);

                DB::table('parts_sales_lines')->where('part_sale_id', $source->id)->get()
                    ->each(fn (object $line) => $this->insertLine(
                        $documentId,
                        'part_sale_line',
                        $line->id,
                        $line->part_id,
                        'part',
                        $line->part_code_snapshot,
                        trim($line->description_snapshot.' '.($line->additional_description_snapshot ?? '')),
                        $line->quantity,
                        $line->unit_price_after_discount_net,
                        $line->discount_amount,
                        $line->vat_rate,
                        $line->net_amount,
                        $line->vat_amount,
                        $line->gross_amount,
                        $line->xero_code_snapshot,
                    ));
            });
    }

    private function backfillSupplierDocuments(): void
    {
        $sources = collect()
            ->merge(DB::table('parts_purchases')->get()->map(fn (object $row): array => ['kind' => 'part_purchase', 'row' => $row]))
            ->merge(DB::table('overheads_transactions')->get()->map(fn (object $row): array => ['kind' => 'overhead', 'row' => $row]))
            ->sortBy(fn (array $entry): string => sprintf(
                '%010d-%s-%010d',
                strtotime((string) ($entry['row']->document_date ?? $entry['row']->date)) ?: 0,
                $entry['kind'],
                $entry['row']->id,
            ))
            ->values();

        foreach ($sources as $entry) {
            $entry['kind'] === 'part_purchase'
                ? $this->backfillPartPurchase($entry['row'])
                : $this->backfillOverhead($entry['row']);
        }
    }

    private function backfillPartPurchase(object $source): void
    {
        $family = $source->type === 'credit_note' ? 'supplier_credit_note' : 'supplier_invoice';
        $number = $this->nextNumber((int) $source->dealer_id, $family);
        $creditedDocumentId = $source->credited_purchase_id
            ? DB::table('parts_purchases')->where('id', $source->credited_purchase_id)->value('financial_document_id')
            : null;
        $documentId = $this->insertDocument(
            source: $source,
            sourceType: 'part_purchase',
            family: $family,
            direction: 'payable',
            documentType: $source->type,
            number: $number,
            contactId: $source->supplier_id,
            name: $source->supplier_name_snapshot,
            address: $source->supplier_address_snapshot,
            email: $source->supplier_email_snapshot,
            phone: $source->supplier_phone_snapshot,
            reference: $source->supplier_reference,
            creditedDocumentId: $creditedDocumentId,
        );

        DB::table('parts_purchases')->where('id', $source->id)->update([
            'financial_document_id' => $documentId,
            'number' => $number,
        ]);

        DB::table('parts_purchases_lines')->where('purchase_id', $source->id)->get()
            ->each(fn (object $line) => $this->insertLine(
                $documentId,
                'part_purchase_line',
                $line->id,
                $line->part_id,
                'part',
                $line->part_code_snapshot,
                trim($line->description_snapshot.' '.($line->additional_description_snapshot ?? '')),
                $line->qty,
                $line->unit_cost_net,
                0,
                $line->vat_rate,
                $line->net_amount,
                $line->vat_amount,
                $line->gross_amount,
                $line->xero_code_snapshot,
            ));
    }

    private function backfillOverhead(object $source): void
    {
        $family = $source->document_type === 'credit_note' ? 'supplier_credit_note' : 'supplier_invoice';
        $number = $this->nextNumber((int) $source->dealer_id, $family);
        $contact = DB::table('contacts')->where('id', $source->contact_id)->first();
        $documentId = $this->insertDocument(
            source: $source,
            sourceType: 'overhead',
            family: $family,
            direction: 'payable',
            documentType: $source->document_type,
            number: $number,
            contactId: $source->contact_id,
            name: $source->contact_name,
            address: $contact?->address,
            email: $contact?->email,
            phone: $contact?->phone_number ?: $contact?->mobile,
            reference: $source->reference,
            creditedDocumentId: null,
        );

        DB::table('overheads_transactions')->where('id', $source->id)->update([
            'financial_document_id' => $documentId,
            'number' => $number,
            'contact_address_snapshot' => $contact?->address,
            'contact_email_snapshot' => $contact?->email,
            'contact_phone_snapshot' => $contact?->phone_number ?: $contact?->mobile,
        ]);

        DB::table('overheads_transactions_lines')->where('transaction_id', $source->id)->get()
            ->each(fn (object $line) => $this->insertLine(
                $documentId,
                'overhead_line',
                $line->id,
                $line->overhead_id,
                'cost',
                null,
                trim($line->overhead_name.' '.($line->description ?? '')),
                $line->qty,
                $line->amount,
                0,
                $line->vat_rate,
                $line->net_amount,
                $line->vat_amount,
                $line->gross_amount,
                $line->xero_code,
            ));
    }

    private function insertDocument(
        object $source,
        string $sourceType,
        string $family,
        string $direction,
        string $documentType,
        int $number,
        mixed $contactId,
        string $name,
        mixed $address,
        mixed $email,
        mixed $phone,
        mixed $reference,
        mixed $creditedDocumentId,
    ): int {
        $dealer = DB::table('dealers')->where('id', $source->dealer_id)->first();
        $date = $source->document_date ?? $source->date;

        return DB::table('financial_documents')->insertGetId([
            'dealer_id' => $source->dealer_id,
            'family' => $family,
            'direction' => $direction,
            'document_type' => $documentType,
            'number' => $number,
            'status' => $source->status ?? 'posted',
            'document_date' => $date,
            'counterparty_id' => $contactId ?: null,
            'counterparty_name_snapshot' => $name,
            'counterparty_address_snapshot' => $this->json($address),
            'counterparty_email_snapshot' => $email ?: null,
            'counterparty_phone_snapshot' => $phone ?: null,
            'reference' => $reference ?: null,
            'currency' => $dealer?->currency ?: 'EUR',
            'net_total' => $source->net_total,
            'vat_total' => $source->vat_total,
            'gross_total' => $source->gross_total,
            'credited_document_id' => $creditedDocumentId ?: null,
            'source_type' => $sourceType,
            'source_id' => $source->id,
            'xero_id' => $source->xero_id ?: null,
            'xero_sync_status' => $source->xero_id ? 'synced' : 'not_synced',
            'posted_at' => $source->posted_at ?? $date,
            'posted_by_user_id' => $source->posted_by_user_id ?? null,
            'created_at' => $source->created_at ?? $date,
            'updated_at' => $source->updated_at ?? $date,
        ]);
    }

    private function insertLine(
        int $documentId,
        string $sourceType,
        int $sourceId,
        mixed $itemId,
        ?string $itemType,
        mixed $code,
        string $description,
        mixed $quantity,
        mixed $unitAmount,
        mixed $discount,
        mixed $vatRate,
        mixed $net,
        mixed $vat,
        mixed $gross,
        mixed $xeroCode,
    ): void {
        DB::table('financial_document_lines')->insert([
            'financial_document_id' => $documentId,
            'source_line_type' => $sourceType,
            'source_line_id' => $sourceId,
            'catalogue_item_id' => $itemId ?: null,
            'catalogue_item_type' => $itemType,
            'code_snapshot' => $code ?: null,
            'description_snapshot' => $description ?: 'Line item',
            'quantity' => abs((float) $quantity),
            'unit_amount_net' => abs((float) $unitAmount),
            'discount_amount' => abs((float) $discount),
            'vat_rate' => abs((float) $vatRate),
            'net_amount' => abs((float) $net),
            'vat_amount' => abs((float) $vat),
            'gross_amount' => abs((float) $gross),
            'xero_code_snapshot' => $xeroCode ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function nextNumber(int $dealerId, string $family): int
    {
        $next = DB::table('document_sequences')
            ->where('dealer_id', $dealerId)
            ->where('family', $family)
            ->value('next_number');
        $number = max(1, (int) $next);

        DB::table('document_sequences')->updateOrInsert(
            ['dealer_id' => $dealerId, 'family' => $family],
            ['next_number' => $number + 1, 'created_at' => now(), 'updated_at' => now()],
        );

        return $number;
    }

    private function json(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            json_decode($value);

            return json_last_error() === JSON_ERROR_NONE ? $value : null;
        }

        return json_encode($value, JSON_THROW_ON_ERROR);
    }
};
