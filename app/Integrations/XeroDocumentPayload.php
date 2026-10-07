<?php

namespace App\Integrations;

use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class XeroDocumentPayload
{
    public function __construct(private XeroAccountingClient $client) {}

    public function deposit(ContactDeposit $deposit): array
    {
        if ($deposit->status === 'deleted' || DecimalMoney::cents($deposit->amount) <= 0) {
            $this->invalid('Only active positive deposit receipts can be sent.');
        }
        $contact = Contact::query()->forDealer($deposit->dealer_id)->findOrFail($deposit->contact_id);
        $this->contactId($contact);
        $bank = trim((string) $deposit->bank_code) ?: (string) Integration::query()->forDealer($deposit->dealer_id)->where('name', 'intXeroContactDepositsBankCode')->value('value');
        if (! $bank || ! filled($deposit->cost_code)) {
            $this->invalid('A deposit account code and bank account are required.');
        }

        return ['endpoint' => 'BankTransactions', 'payload' => ['BankTransactions' => [[
            'Type' => 'RECEIVE-OVERPAYMENT', 'Contact' => ['ContactID' => $contact->xero_id], 'Date' => $deposit->created->toDateString(),
            'LineAmountTypes' => 'NoTax', 'BankAccount' => [Str::isUuid($bank) ? 'AccountID' : 'Code' => $bank],
            'Reference' => 'DEP-'.$deposit->id.($deposit->note ? ' '.$deposit->note : ''),
            'LineItems' => [['Description' => 'Deposit taken by '.$deposit->user_name, 'Quantity' => 1, 'UnitAmount' => (float) $deposit->amount,
                'AccountCode' => $deposit->cost_code, 'TaxType' => 'NONE']],
        ]]]];
    }

    public function document(FinancialDocument $document, array $selections): array
    {
        if ($document->status !== 'posted' || $document->document_type === FinancialDocumentType::Quote || ! $document->document_date) {
            $this->invalid('Only posted invoices and credit notes can be sent.');
        }
        $contact = Contact::query()->forDealer($document->dealer_id)->find($document->counterparty_id);
        if (! $contact) {
            $this->invalid('Select a dealer contact for this document before sending to Xero.');
        }
        $this->contactId($contact);
        $catalogue = $this->client->catalogue($document->dealer_id);
        $accounts = collect($catalogue['accounts'])->keyBy('Code');
        $taxes = collect($catalogue['rates'])->keyBy('TaxType');
        $items = [];
        $trackingCatalogue = collect($selections)->contains(fn ($selection) => ! empty($selection['tracking']))
            ? $this->client->tracking($document->dealer_id) : [];
        $net = $vat = 0;
        foreach ($document->lines as $line) {
            $account = trim((string) ($selections[$line->id]['account'] ?? $line->xero_code_snapshot));
            $taxType = trim((string) ($selections[$line->id]['tax_type'] ?? (DecimalMoney::cents($line->vat_amount) === 0 ? 'NONE' : '')));
            if ($account === '' || ! $accounts->has($account)) {
                $this->invalid('Select an active Xero account for every document line.');
            }
            if (! $taxes->has($taxType) || abs((float) ($taxes[$taxType]['EffectiveRate'] ?? $taxes[$taxType]['DisplayTaxRate'] ?? -1) - (float) $line->vat_rate) > 0.001) {
                $this->invalid('Select a Xero tax rate matching the VAT percentage on every line.');
            }
            $net += DecimalMoney::cents($line->net_amount);
            $vat += DecimalMoney::cents($line->vat_amount);
            // Send the discounted, rounded snapshot amounts; do not recalculate catalogue prices.
            $tracking = $this->tracking($selections[$line->id]['tracking'] ?? [], $trackingCatalogue);
            $items[] = ['Description' => $line->description_snapshot.' (Qty '.$line->quantity.')', 'Quantity' => 1,
                'UnitAmount' => (float) $line->net_amount, 'AccountCode' => $account, 'TaxType' => $taxType, 'TaxAmount' => (float) $line->vat_amount,
                ...($tracking ? ['Tracking' => $tracking] : [])];
        }
        if (! $items || $net !== DecimalMoney::cents($document->net_total) || $vat !== DecimalMoney::cents($document->vat_total)
            || $net + $vat !== DecimalMoney::cents($document->gross_total)) {
            $this->invalid('The document lines do not reconcile to its financial totals.');
        }
        $credit = $document->document_type === FinancialDocumentType::CreditNote;
        $endpoint = $credit ? 'CreditNotes' : 'Invoices';
        $record = ['Type' => ($document->direction === FinancialDocumentDirection::Receivable ? 'ACCREC' : 'ACCPAY').($credit ? 'CREDIT' : ''),
            'Contact' => ['ContactID' => $contact->xero_id], 'Date' => $document->document_date->toDateString(), 'CurrencyCode' => $document->currency,
            'LineAmountTypes' => 'Exclusive', 'Status' => 'AUTHORISED', 'Reference' => $document->reference ?: $document->label(), 'LineItems' => $items,
            $credit ? 'CreditNoteNumber' : 'InvoiceNumber' => $document->label()];
        if (! $credit) {
            $record['DueDate'] = $document->document_date->toDateString();
        }

        return ['endpoint' => $endpoint, 'payload' => [$endpoint => [$record]]];
    }

    private function tracking(array $selections, array $catalogue): array
    {
        if (count($selections) > 2) {
            $this->invalid('A Xero line supports at most two tracking categories.');
        }
        $result = [];
        foreach ($selections as $categoryId => $optionId) {
            if (! filled($optionId)) {
                continue;
            }
            $category = collect($catalogue)->firstWhere('id', $categoryId);
            $option = collect($category['options'] ?? [])->firstWhere('id', $optionId);
            if (! $category || ! $option) {
                $this->invalid('Select an active tracking option from this Xero organisation.');
            }
            $result[] = ['TrackingCategoryID' => $categoryId, 'TrackingOptionID' => $optionId, 'Name' => $category['name'], 'Option' => $option['name']];
        }

        return $result;
    }

    private function contactId(Contact $contact): void
    {
        if (! Str::isUuid($contact->xero_id ?? '')) {
            $this->invalid('Link this contact to a Xero ContactID first.');
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['xero' => $message]);
    }
}
