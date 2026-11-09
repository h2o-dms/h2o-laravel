<?php

namespace App\Documents;

use App\FinancialDocuments\FinancialDocumentData;
use App\Models\FinancialDocument;
use App\Models\JobCard;
use App\Models\OverheadTransaction;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\Sale;
use App\Models\VehicleSaleCreditNote;
use App\Overheads\OverheadTransactionData;
use App\Parts\Purchases\PartPurchaseData;
use App\Parts\Sales\PartSaleData;
use App\Sales\SalePaymentSummary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

final class InvoiceData
{
    public function resolve(string $type, int $id): Model
    {
        $class = match ($type) {
            'document' => FinancialDocument::class, 'vehicle_sale' => Sale::class,
            'job_card' => JobCard::class, 'part_sale' => PartSale::class, 'part_purchase' => PartPurchase::class,
            default => abort(404),
        };
        $record = $class::query()->forCurrentDealer()->findOrFail($id);
        Gate::authorize('view', $record);
        if ($record instanceof FinancialDocument) {
            abort_unless($record->status === 'posted', 422, 'Only posted documents can be downloaded.');
        } else {
            abort_unless(match ($type) {
                'vehicle_sale' => $record->status === 'sold', 'job_card' => strtolower($record->status) === 'closed',
                default => in_array($record->status, ['posted', 'active', 'completed'], true) && (($record instanceof PartSale ? $record->document_type?->value : 'invoice')) !== 'quote',
            }, 422, 'Only issued invoices and credit notes can be downloaded.');
        }

        return $record;
    }

    public function data(Model $record): array
    {
        $sale = $record instanceof Sale ? $record : null;
        if (! $record instanceof FinancialDocument && $record->financial_document_id) {
            $record = FinancialDocument::query()->forDealer($record->dealer_id)->findOrFail($record->financial_document_id);
        }
        if ($record instanceof FinancialDocument) {
            $record->loadMissing(['dealer', 'lines', 'creditedDocument', 'postedBy']);
            $sale ??= $record->source_type === 'vehicle_sale' ? Sale::query()->forDealer($record->dealer_id)->find($record->source_id) : null;

            return [...FinancialDocumentData::forShow($record), ...($sale ? SalePaymentSummary::forSale($sale, $record->gross_total) : []), 'dealer' => $record->dealer, 'document_id' => $record->id, 'vehicle_allocations' => $record->source_type === 'overhead' ? (OverheadTransactionData::forShow(OverheadTransaction::query()->forDealer($record->dealer_id)->findOrFail($record->source_id))['vehicle_allocations']) : [], 'margin_scheme' => $this->marginScheme($record)];
        }
        $record->loadMissing('dealer');
        $base = ['dealer' => $record->dealer, 'document_id' => null, 'currency' => $record->dealer->currency ?: 'EUR', 'reference' => $record->reference, 'credited_document' => null, 'margin_scheme' => $this->marginScheme($record)];
        if ($record instanceof Sale) {
            $record->loadMissing(['vehicle', 'financial', 'extra', 'charges']);
            $net = $record->financial?->invoice_net ?? $record->net_invoice ?? $record->retail_price;
            $vat = $record->financial?->invoice_vat ?? $record->vat ?? 0;
            $gross = $record->financial?->invoice_gross ?? ($net + $vat);

            return [...$base, ...SalePaymentSummary::forSale($record, (string) $gross), 'document' => 'Vehicle invoice '.($record->xero_id ?: '#'.$record->id), 'type_label' => 'Invoice',
                'counterparty' => $record->customer_name, 'counterparty_address' => $record->financial?->customer_address_snapshot ?? [],
                'counterparty_email' => $record->financial?->customer_email_snapshot, 'counterparty_phone' => $record->financial?->customer_phone_snapshot,
                'document_date' => $record->date?->toDateString(), 'net_total' => $net, 'vat_total' => $vat, 'gross_total' => $gross,
                'lines' => [['description' => trim($record->vehicle?->registration.' '.$record->vehicle?->make_name.' '.$record->vehicle?->model_name), 'code' => $record->vehicle?->stock_number, 'quantity' => '1', 'unit_amount_net' => $net, 'vat_rate' => null, 'net_amount' => $net, 'vat_amount' => $vat, 'gross_amount' => $gross]],
            ];
        }
        if ($record instanceof JobCard) {
            $record->loadMissing(['jobCardLines', 'extra']);
            $lines = $record->jobCardLines->map(fn ($line) => ['description' => trim($line->description.' '.$line->additional_description), 'code' => $line->code, 'quantity' => $line->qty, 'unit_amount_net' => $line->price, 'vat_rate' => $line->vat, 'net_amount' => $line->total, 'vat_amount' => round($line->total * $line->vat / 100, 2), 'gross_amount' => round($line->total * (1 + $line->vat / 100), 2)])->all();
            $net = $record->closure_net_total ?? $record->total;
            $vat = $record->closure_vat_total ?? array_sum(array_column($lines, 'vat_amount'));

            return [...$base, 'document' => 'Service invoice '.($record->xero_id ?: '#'.$record->number), 'type_label' => 'Invoice', 'counterparty' => $record->contact_name, 'counterparty_address' => $record->address ?? [], 'counterparty_email' => $record->contact_email, 'counterparty_phone' => $record->contact_phone, 'document_date' => ($record->closure_document_date ?? $record->date)?->toDateString(), 'net_total' => $net, 'vat_total' => $vat, 'gross_total' => $record->closure_gross_total ?? $net + $vat, 'lines' => $lines];
        }
        $record->loadMissing('lines');
        $isSale = $record instanceof PartSale;
        $data = $isSale ? PartSaleData::forShow($record) : PartPurchaseData::forShow($record);
        $prefix = $isSale ? 'customer' : 'supplier';

        return [...$base, ...$data, 'counterparty' => $data[$prefix], 'counterparty_address' => $data[$prefix.'_address'], 'counterparty_email' => $data[$prefix.'_email'], 'counterparty_phone' => $data[$prefix.'_phone'], 'lines' => $record->lines->map(fn ($line) => ['description' => trim($line->description_snapshot.' '.$line->additional_description_snapshot), 'code' => $line->part_code_snapshot, 'quantity' => $line->quantity ?? $line->qty, 'unit_amount_net' => $line->unit_price_net ?? $line->unit_cost_net, 'vat_rate' => $line->vat_rate, 'net_amount' => $line->net_amount, 'vat_amount' => $line->vat_amount, 'gross_amount' => $line->gross_amount])->all()];
    }

    private function marginScheme(Model $record): bool
    {
        $sale = $record instanceof Sale ? $record : null;
        if ($record instanceof FinancialDocument) {
            $source = $record->creditedDocument ?? $record;
            $saleId = match ($source->source_type) {
                'vehicle_sale' => $source->source_id,
                'vehicle_sale_credit_note' => VehicleSaleCreditNote::query()->forDealer($record->dealer_id)->whereKey($source->source_id)->value('sale_id'),
                default => null,
            };
            $sale = $saleId ? Sale::query()->forDealer($record->dealer_id)->find($saleId) : null;
        }
        if (! $sale) {
            return false;
        }
        $sale->loadMissing(['financial', 'extra']);

        return strtolower((string) ($sale->financial?->vat_scheme ?? $sale->extra?->vat_scheme ?? 'margin')) === 'margin';
    }
}
