<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('parts_sales', 'legacy_credited_sale_id')) {
            return;
        }

        foreach ([
            'invoice' => ['invoice', 'sale'],
            'quote' => ['quote'],
            'credit_note' => ['credit', 'credit note', 'credit-note', 'credit_note', 'creditnote'],
        ] as $documentType => $legacyTypes) {
            DB::table('parts_sales')
                ->whereIn(DB::raw('LOWER(TRIM(legacy_document_type))'), $legacyTypes)
                ->update([
                    'document_type' => $documentType,
                    'status' => $documentType === 'quote' ? 'draft' : 'posted',
                ]);
        }

        $creditLinks = DB::table('parts_sales as credit')
            ->join('parts_sales as source', function ($join): void {
                $join->on('source.id', '=', 'credit.legacy_credited_sale_id')
                    ->on('source.dealer_id', '=', 'credit.dealer_id')
                    ->where('source.document_type', 'invoice');
            })
            ->whereNotNull('credit.legacy_credited_sale_id')
            ->where('credit.legacy_credited_sale_id', '>', 0)
            ->whereColumn('credit.legacy_credited_sale_id', '<>', 'credit.id')
            ->pluck('credit.legacy_credited_sale_id', 'credit.id');

        foreach ($creditLinks as $creditId => $sourceId) {
            DB::table('parts_sales')->where('id', $creditId)->update([
                'credited_sale_id' => $sourceId,
                'document_type' => 'credit_note',
                'status' => 'posted',
            ]);
        }
    }

    public function down(): void
    {
        DB::table('parts_sales')
            ->whereNotNull('legacy_credited_sale_id')
            ->whereColumn('credited_sale_id', 'legacy_credited_sale_id')
            ->update(['credited_sale_id' => null]);
    }
};
