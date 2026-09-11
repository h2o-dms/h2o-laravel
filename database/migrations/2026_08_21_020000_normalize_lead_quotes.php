<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->string('status', 35)->default('draft')->after('version')->index();
            $table->date('document_date')->nullable()->after('status')->index();
            $table->string('currency_code', 3)->nullable()->after('note');
            $table->decimal('net_total', 14, 2)->default(0)->after('currency_code');
            $table->decimal('vat_total', 14, 2)->default(0)->after('net_total');
            $table->decimal('gross_total', 14, 2)->default(0)->after('vat_total');
            $table->json('lead_address_snapshot')->nullable()->after('lead_name');
            $table->string('lead_email_snapshot')->nullable()->after('lead_address_snapshot');
            $table->string('lead_phone_snapshot')->nullable()->after('lead_email_snapshot');
            $table->string('apr_name_snapshot')->nullable()->after('apr_id');
            $table->json('apr_periods_snapshot')->nullable()->after('apr_name_snapshot');
            $table->integer('created_by_user_id')->nullable()->after('apr_periods_snapshot');
            $table->integer('updated_by_user_id')->nullable()->after('created_by_user_id');
            $table->timestamps();

            $table->foreign('created_by_user_id')
                ->references('id')->on('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('updated_by_user_id')
                ->references('id')->on('users')->restrictOnDelete()->cascadeOnUpdate();
        });

        if (! Schema::hasColumn('quotes', 'sent_at')) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->timestamp('sent_at')->nullable()->after('updated_by_user_id');
            });
        }

        Schema::table('quotes_lines', function (Blueprint $table): void {
            $table->integer('item_id')->nullable()->change();
            $table->decimal('qty', 12, 3)->change();
            $table->decimal('price', 14, 2)->change();
            $table->decimal('vat', 5, 2)->change();
            $table->decimal('discount', 5, 2)->change();
            $table->decimal('total', 14, 2)->change();
            $table->decimal('quantity', 12, 3)->default(1)->after('item_type');
            $table->decimal('unit_price_net', 14, 2)->default(0)->after('quantity');
            $table->decimal('discount_rate', 5, 2)->default(0)->after('unit_price_net');
            $table->decimal('discount_amount', 14, 2)->default(0)->after('discount_rate');
            $table->decimal('vat_rate', 5, 2)->default(0)->after('discount_amount');
            $table->decimal('net_amount', 14, 2)->default(0)->after('vat_rate');
            $table->decimal('vat_amount', 14, 2)->default(0)->after('net_amount');
            $table->decimal('gross_amount', 14, 2)->default(0)->after('vat_amount');
            $table->string('item_code_snapshot')->nullable()->after('gross_amount');
            $table->string('item_description_snapshot', 1000)->default('')->after('item_code_snapshot');
            $table->text('additional_description_snapshot')->nullable()->after('item_description_snapshot');
            $table->timestamps();

            $table->index(['item_type', 'item_id'], 'quote_lines_item_lookup_index');
        });

        Schema::table('quote_templates', function (Blueprint $table): void {
            $table->integer('created_by_user_id')->nullable()->after('lines');
            $table->integer('updated_by_user_id')->nullable()->after('created_by_user_id');
            $table->timestamp('archived_at')->nullable()->after('updated_by_user_id');
            $table->timestamps();

            $table->foreign('created_by_user_id')
                ->references('id')->on('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('updated_by_user_id')
                ->references('id')->on('users')->restrictOnDelete()->cascadeOnUpdate();
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->string('documentable_type', 50);
            $table->unsignedBigInteger('documentable_id');
            $table->string('category', 35)->default('attachment');
            $table->string('name');
            $table->string('storage_disk', 50)->default('local');
            $table->string('storage_key');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->integer('uploaded_by_user_id')->nullable();
            $table->timestamps();

            $table->index(
                ['dealer_id', 'documentable_type', 'documentable_id'],
                'documents_owner_index',
            );
            $table->foreign('dealer_id')
                ->references('id')->on('dealers')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('uploaded_by_user_id')
                ->references('id')->on('users')->restrictOnDelete()->cascadeOnUpdate();
        });

        $this->backfillLegacyQuotes();
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');

        Schema::table('quote_templates', function (Blueprint $table): void {
            $table->dropForeign(['created_by_user_id']);
            $table->dropForeign(['updated_by_user_id']);
            $table->dropColumn([
                'created_by_user_id',
                'updated_by_user_id',
                'archived_at',
                'created_at',
                'updated_at',
            ]);
        });

        Schema::table('quotes_lines', function (Blueprint $table): void {
            $table->dropIndex('quote_lines_item_lookup_index');
            $table->dropColumn([
                'quantity',
                'unit_price_net',
                'discount_rate',
                'discount_amount',
                'vat_rate',
                'net_amount',
                'vat_amount',
                'gross_amount',
                'item_code_snapshot',
                'item_description_snapshot',
                'additional_description_snapshot',
                'created_at',
                'updated_at',
            ]);
            $table->integer('item_id')->nullable(false)->change();
            $table->decimal('qty', 5, 2)->change();
            $table->decimal('price', 10, 2)->change();
            $table->decimal('vat', 4, 2)->change();
            $table->decimal('discount', 10, 2)->change();
            $table->decimal('total', 10, 2)->change();
        });

        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropForeign(['created_by_user_id']);
            $table->dropForeign(['updated_by_user_id']);
            $table->dropColumn([
                'status',
                'document_date',
                'currency_code',
                'net_total',
                'vat_total',
                'gross_total',
                'lead_address_snapshot',
                'lead_email_snapshot',
                'lead_phone_snapshot',
                'apr_name_snapshot',
                'apr_periods_snapshot',
                'created_by_user_id',
                'updated_by_user_id',
                'sent_at',
                'created_at',
                'updated_at',
            ]);
        });
    }

    private function backfillLegacyQuotes(): void
    {
        DB::table('quotes_lines')
            ->orderBy('id')
            ->eachById(function (object $line): void {
                $quantity = (float) $line->qty;
                $unitPrice = (float) $line->price;
                $discountRate = (float) $line->discount;
                $base = round($unitPrice * $quantity, 2);
                $discount = round($base * $discountRate / 100, 2);
                $net = round($base - $discount, 2);
                $vat = round($net * (float) $line->vat / 100, 2);

                DB::table('quotes_lines')->where('id', $line->id)->update([
                    'item_id' => (int) $line->item_id > 0 ? $line->item_id : null,
                    'quantity' => number_format($quantity, 3, '.', ''),
                    'unit_price_net' => number_format($unitPrice, 2, '.', ''),
                    'discount_rate' => number_format($discountRate, 2, '.', ''),
                    'discount_amount' => number_format($discount, 2, '.', ''),
                    'vat_rate' => number_format((float) $line->vat, 2, '.', ''),
                    'net_amount' => number_format($net, 2, '.', ''),
                    'vat_amount' => number_format($vat, 2, '.', ''),
                    'gross_amount' => number_format($net + $vat, 2, '.', ''),
                    'item_code_snapshot' => $line->code,
                    'item_description_snapshot' => $line->description,
                    'additional_description_snapshot' => $line->additional_description,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            });

        DB::table('quotes')
            ->orderBy('id')
            ->eachById(function (object $quote): void {
                $totals = DB::table('quotes_lines')
                    ->where('quote_id', $quote->id)
                    ->selectRaw('COALESCE(SUM(net_amount), 0) AS net_total')
                    ->selectRaw('COALESCE(SUM(vat_amount), 0) AS vat_total')
                    ->first();
                $lead = DB::table('leads')->where('id', $quote->lead_id)->first();
                $dealer = DB::table('dealers')->where('id', $quote->dealer_id)->first();
                $apr = $quote->apr_id
                    ? DB::table('aprs')->where('id', $quote->apr_id)->first()
                    : null;
                $net = (float) ($totals->net_total ?? 0);
                $vat = (float) ($totals->vat_total ?? 0);

                DB::table('quotes')->where('id', $quote->id)->update([
                    'status' => 'issued',
                    'document_date' => $quote->date,
                    'currency_code' => $dealer->currency ?? 'EUR',
                    'net_total' => number_format($net, 2, '.', ''),
                    'vat_total' => number_format($vat, 2, '.', ''),
                    'gross_total' => number_format($net + $vat, 2, '.', ''),
                    'lead_address_snapshot' => $lead->address ?? null,
                    'lead_email_snapshot' => $lead->email ?? null,
                    'lead_phone_snapshot' => ($lead->mobile_number ?? null) ?: ($lead->phone_number ?? null),
                    'apr_name_snapshot' => $apr->name ?? null,
                    'apr_periods_snapshot' => $apr->periods ?? null,
                    'created_at' => $quote->date,
                    'updated_at' => $quote->update_date ?? $quote->date,
                ]);
            });
    }
};
