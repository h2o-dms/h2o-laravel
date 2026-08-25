<?php

namespace App\FinancialDocuments;

use App\Models\Contact;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use LogicException;

final class FinancialDocumentRegistrar
{
    /**
     * @param array{
     *   family:FinancialDocumentFamily,direction:FinancialDocumentDirection,type:FinancialDocumentType,
     *   number:int,date:string,contact?:?Contact,name:string,address?:array<string,mixed>|null,email?:?string,
     *   phone?:?string,reference?:?string,currency:string,net:string,vat:string,gross:string,
     *   xero_id?:?string,credited_document_id?:?int,
     *   lines:array<int,array{source_type:string,source_id:int,credited_source_type?:?string,
     *   credited_source_id?:?int,item_id?:?int,item_type?:?string,code?:?string,description:string,
     *   quantity:string,unit_net:string,discount?:string,vat_rate:string,net:string,vat:string,gross:string,
     *   xero_code?:?string}>
     * } $data
     */
    public function register(
        Model $source,
        string $sourceType,
        array $data,
        User $actor,
    ): FinancialDocument {
        if (FinancialDocument::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $source->getKey())
            ->exists()) {
            throw new LogicException('This source has already been registered as a financial document.');
        }

        $document = FinancialDocument::query()->create([
            'dealer_id' => $actor->dealer_id,
            'family' => $data['family'],
            'direction' => $data['direction'],
            'document_type' => $data['type'],
            'number' => $data['number'],
            'status' => 'posted',
            'document_date' => $data['date'],
            'counterparty_id' => ($data['contact'] ?? null)?->getKey(),
            'counterparty_name_snapshot' => $data['name'],
            'counterparty_address_snapshot' => $data['address'] ?? [],
            'counterparty_email_snapshot' => $data['email'] ?? null,
            'counterparty_phone_snapshot' => $data['phone'] ?? null,
            'reference' => $data['reference'] ?? null,
            'currency' => $data['currency'],
            'net_total' => $data['net'],
            'vat_total' => $data['vat'],
            'gross_total' => $data['gross'],
            'credited_document_id' => $data['credited_document_id'] ?? null,
            'source_type' => $sourceType,
            'source_id' => $source->getKey(),
            'xero_id' => $data['xero_id'] ?? null,
            'xero_sync_status' => filled($data['xero_id'] ?? null) ? 'synced' : 'not_synced',
            'posted_at' => now('UTC'),
            'posted_by_user_id' => $actor->getKey(),
        ]);

        foreach ($data['lines'] as $lineData) {
            $creditedLineId = null;

            if (filled($lineData['credited_source_type'] ?? null)
                && filled($lineData['credited_source_id'] ?? null)) {
                $creditedLineId = FinancialDocumentLine::query()
                    ->where('source_line_type', $lineData['credited_source_type'])
                    ->where('source_line_id', $lineData['credited_source_id'])
                    ->value('id');
            }

            $document->lines()->create([
                'source_line_type' => $lineData['source_type'],
                'source_line_id' => $lineData['source_id'],
                'credited_line_id' => $creditedLineId,
                'catalogue_item_id' => $lineData['item_id'] ?? null,
                'catalogue_item_type' => $lineData['item_type'] ?? null,
                'code_snapshot' => $lineData['code'] ?? null,
                'description_snapshot' => $lineData['description'],
                'quantity' => $lineData['quantity'],
                'unit_amount_net' => $lineData['unit_net'],
                'discount_amount' => $lineData['discount'] ?? '0.00',
                'vat_rate' => $lineData['vat_rate'],
                'net_amount' => $lineData['net'],
                'vat_amount' => $lineData['vat'],
                'gross_amount' => $lineData['gross'],
                'xero_code_snapshot' => $lineData['xero_code'] ?? null,
            ]);
        }

        $source->update(['financial_document_id' => $document->getKey()]);

        return $document->load('lines');
    }
}
