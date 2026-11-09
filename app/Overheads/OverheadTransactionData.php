<?php

namespace App\Overheads;

use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\AppliedCost;
use App\Models\OverheadTransaction;
use App\Models\OverheadTransactionDocument;
use App\Models\OverheadTransactionLine;

final class OverheadTransactionData
{
    /** @return array<string, mixed> */
    public static function forIndex(OverheadTransaction $transaction): array
    {
        $type = self::type($transaction);

        return [
            'id' => (int) $transaction->getKey(),
            'document' => self::label($transaction),
            'type' => $type->value,
            'transaction_type' => $transaction->transaction_type,
            'type_label' => $type->label(),
            'supplier' => $transaction->contact_name,
            'supplier_reference' => $transaction->reference,
            'document_date' => $transaction->date?->toDateString(),
            'net_total' => $transaction->net_total,
            'vat_total' => $transaction->vat_total,
            'gross_total' => $transaction->gross_total,
            'line_count' => (int) ($transaction->lines_count ?? 0),
            'xero_status' => $transaction->xero_sync_status,
            'xero_id' => $transaction->xero_id,
            'status' => $transaction->status,
            'custom_fields' => [],
            'url' => route('app.overheads.show', $transaction),
        ];
    }

    /** @return array<string, mixed> */
    public static function forShow(OverheadTransaction $transaction): array
    {
        return [
            ...self::forIndex($transaction),
            'supplier_id' => (int) $transaction->contact_id,
            'supplier_address' => self::address($transaction->contact_address_snapshot),
            'supplier_email' => $transaction->contact_email_snapshot,
            'supplier_phone' => $transaction->contact_phone_snapshot,
            'xero_tracking' => $transaction->xero_tracking ?? [],
            'vehicle_allocations' => AppliedCost::query()->forDealer($transaction->dealer_id)->with('vehicle:id,registration,stock_number,make_name,model_name')
                ->whereIn('source_type', ['transaction', 'overhead'])->where('source_id', $transaction->id)->where('status', 'active')->get()
                ->map(fn ($cost) => ['id' => $cost->id, 'stock_number' => $cost->vehicle?->stock_number, 'vat_rate' => $cost->vat_rate, 'vehicle' => trim($cost->vehicle?->registration.' '.$cost->vehicle?->make_name.' '.$cost->vehicle?->model_name), 'url' => $cost->vehicle ? route('app.vehicles.show', $cost->vehicle) : null, 'name' => $cost->cost_name_snapshot, 'net' => $cost->amount, 'vat' => $cost->vat, 'gross' => $cost->gross_amount])->all(),
            'xero_error' => $transaction->xero_sync_error,
            'credited_transaction' => $transaction->creditedTransaction ? [
                'id' => (int) $transaction->creditedTransaction->getKey(),
                'document' => self::label($transaction->creditedTransaction),
                'url' => route('app.overheads.show', $transaction->creditedTransaction),
            ] : null,
            'posted_at' => $transaction->posted_at?->toIso8601String(),
            'posted_by' => $transaction->postedBy?->name ?: $transaction->added_by,
            'lines' => $transaction->lines->map(fn (OverheadTransactionLine $line): array => [
                'id' => (int) $line->getKey(),
                'overhead_id' => (int) $line->overhead_id,
                'overhead_name' => $line->overhead_name,
                'description' => $line->description,
                'quantity' => $line->qty,
                'unit_amount_net' => $line->amount,
                'vat_rate' => $line->vat_rate,
                'net_amount' => $line->net_amount,
                'vat_amount' => $line->vat_amount,
                'gross_amount' => $line->gross_amount,
                'xero_code' => $line->xero_code,
            ])->values()->all(),
            'documents' => $transaction->documents->map(fn (OverheadTransactionDocument $document): array => [
                'id' => (int) $document->getKey(),
                'name' => $document->name,
                'mime' => $document->mime,
                'size' => $document->size,
                'created_at' => ($document->created_at ?: $document->created)?->toIso8601String(),
                'created_by' => $document->createdBy?->name,
                'download_url' => route('app.overheads.documents.download', [$transaction, $document]),
                'delete_url' => route('app.overheads.documents.destroy', [$transaction, $document]),
            ])->values()->all(),
        ];
    }

    public static function label(OverheadTransaction $transaction): string
    {
        $family = self::type($transaction) === FinancialDocumentType::CreditNote
            ? FinancialDocumentFamily::SupplierCreditNote
            : FinancialDocumentFamily::SupplierInvoice;

        if ($transaction->transaction_type === 'sales') {
            $family = self::type($transaction) === FinancialDocumentType::CreditNote ? FinancialDocumentFamily::CreditNote : FinancialDocumentFamily::Invoice;
        }

        return $family->prefix().'-'.str_pad((string) $transaction->number, 6, '0', STR_PAD_LEFT);
    }

    private static function type(OverheadTransaction $transaction): FinancialDocumentType
    {
        return $transaction->document_type instanceof FinancialDocumentType
            ? $transaction->document_type
            : FinancialDocumentType::from((string) $transaction->document_type);
    }

    private static function address(mixed $value): array
    {
        $address = is_array($value) ? $value : [];

        return [
            'line_1' => (string) ($address['address line 1'] ?? $address['line_1'] ?? ''),
            'line_2' => (string) ($address['address line 2'] ?? $address['line_2'] ?? ''),
            'town' => (string) ($address['town'] ?? ''),
            'county' => (string) ($address['county'] ?? ''),
            'postcode' => (string) ($address['postcode'] ?? ''),
            'country' => (string) ($address['country'] ?? ''),
        ];
    }
}
