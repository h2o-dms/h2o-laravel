<?php

namespace App\Quotes;

use App\Models\Document;
use App\Models\Quote;
use App\Models\QuoteLine;

final class QuoteData
{
    /** @return array<string, mixed> */
    public static function forIndex(Quote $quote): array
    {
        return [
            'id' => (int) $quote->getKey(),
            'type' => $quote->type ?: 'sales',
            'document' => self::documentLabel($quote),
            'document_date' => $quote->document_date?->toDateString()
                ?? $quote->date?->toDateString(),
            'lead' => $quote->lead_name,
            'lead_id' => (int) $quote->lead_id,
            'status' => $quote->status,
            'reference' => $quote->reference,
            'net_total' => $quote->net_total,
            'vat_total' => $quote->vat_total,
            'gross_total' => $quote->gross_total,
            'line_count' => (int) ($quote->quote_lines_count ?? 0),
            'document_count' => (int) ($quote->documents_count ?? 0),
            'salesperson' => $quote->createdBy?->name ?: $quote->added_by,
            'custom_fields' => [],
            'url' => route('app.quotes.show', $quote),
        ];
    }

    /** @return array<string, mixed> */
    public static function forShow(Quote $quote): array
    {
        return [
            ...self::forIndex($quote),
            'version' => (int) $quote->version,
            'lead_url' => route('app.leads.show', $quote->lead_id),
            'lead_address' => self::address($quote->lead_address_snapshot),
            'lead_email' => $quote->lead_email_snapshot,
            'lead_phone' => $quote->lead_phone_snapshot,
            'note' => $quote->note,
            'trade_in' => $quote->trade_in,
            'apr' => $quote->apr_name_snapshot ? [
                'name' => $quote->apr_name_snapshot,
                'periods' => $quote->apr_periods_snapshot ?? [],
            ] : null,
            'currency_code' => $quote->currency_code ?: 'EUR',
            'created_at' => $quote->created_at?->toIso8601String(),
            'emailed_at' => $quote->sent_at?->toIso8601String(),
            'printed_at' => $quote->printed_at?->toIso8601String(),
            'updated_at' => $quote->updated_at?->toIso8601String(),
            'lines' => $quote->quoteLines
                ->map(fn (QuoteLine $line): array => self::line($line))
                ->values()
                ->all(),
            'documents' => $quote->documents
                ->map(fn (Document $document): array => [
                    'id' => (int) $document->getKey(),
                    'category' => $document->category,
                    'name' => $document->name,
                    'mime' => $document->mime,
                    'size' => $document->size ? (int) $document->size : null,
                    'download_url' => route('app.quotes.documents.download', [$quote, $document]),
                    'delete_url' => route('app.quotes.documents.destroy', [$quote, $document]),
                ])
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function forForm(Quote $quote): array
    {
        return [
            'id' => (int) $quote->getKey(),
            'document' => self::documentLabel($quote),
            'lead_id' => (int) $quote->lead_id,
            'lead_name' => $quote->lead_name,
            'type' => $quote->type ?: 'sales',
            'trade_in' => $quote->trade_in,
            'document_date' => $quote->document_date?->toDateString()
                ?? $quote->date?->toDateString(),
            'reference' => $quote->reference ?? '',
            'note' => $quote->note ?? '',
            'apr_id' => $quote->apr_id ? (int) $quote->apr_id : null,
            'lines' => $quote->quoteLines
                ->map(fn (QuoteLine $line): array => self::line($line))
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function line(QuoteLine $line): array
    {
        return [
            'id' => (int) $line->getKey(),
            'item_type' => $line->item_type,
            'item_id' => $line->item_id ? (int) $line->item_id : null,
            'item_code' => $line->item_code_snapshot ?: $line->code,
            'description' => $line->item_description_snapshot ?: $line->description,
            'additional_description' => $line->additional_description_snapshot
                ?: ($line->additional_description ?? ''),
            'quantity' => $line->quantity ?: $line->qty,
            'unit_price_net' => $line->unit_price_net ?: $line->price,
            'discount_rate' => $line->discount_rate ?: $line->discount,
            'discount_amount' => $line->discount_amount,
            'vat_type_id' => $line->vat_type_id ? (int) $line->vat_type_id : null,
            'vat_rate' => $line->vat_rate ?: $line->vat,
            'net_amount' => $line->net_amount ?: $line->total,
            'vat_amount' => $line->vat_amount,
            'gross_amount' => $line->gross_amount,
        ];
    }

    public static function documentLabel(Quote $quote): string
    {
        if (filled($quote->xero_id)) {
            return (string) $quote->xero_id;
        }

        $label = 'QUOTE-'.str_pad((string) $quote->number, 4, '0', STR_PAD_LEFT);

        return (int) $quote->version > 1 ? "{$label}-V{$quote->version}" : $label;
    }

    /** @return array{line_1:string,line_2:string,town:string,county:string,postcode:string,country:string} */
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
