<?php

namespace App\Integrations;

use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\JobCard;
use App\Models\JobCardCreditNote;
use App\Models\OverheadTransaction;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\PaymentPartner;
use App\Models\Sale;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Models\XeroSync;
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
        $contactId = $this->linkedContactId($contact, $deposit->dealer_id);
        $bank = trim((string) $deposit->bank_code) ?: (string) Integration::query()->forDealer($deposit->dealer_id)->where('name', 'intXeroContactDepositsBankCode')->value('value');
        if (! $bank || ! filled($deposit->cost_code)) {
            $this->invalid('A deposit account code and bank account are required.');
        }

        return ['endpoint' => 'BankTransactions', 'payload' => ['BankTransactions' => [[
            'Type' => 'RECEIVE-OVERPAYMENT', 'Contact' => ['ContactID' => $contactId], 'Date' => $deposit->created->toDateString(),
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
        $contactId = $this->documentContactId($document);
        $catalogue = $this->client->catalogue($document->dealer_id);
        $accounts = collect($catalogue['accounts'])->keyBy('Code');
        $taxes = collect($catalogue['rates'])->keyBy('TaxType');
        $items = [];
        $savedTracking = $document->lines->contains(fn ($line) => ! isset($selections[$line->id]['tracking']))
            ? $this->documentTracking($document) : [];
        $trackingCatalogue = $savedTracking || collect($selections)->contains(fn ($selection) => ! empty($selection['tracking']))
            ? $this->client->tracking($document->dealer_id) : [];
        $trackingDefaults = $this->trackingDefaults($savedTracking, $trackingCatalogue);
        $fallbackCode = $this->fallbackCode($document);
        $net = $vat = 0;
        foreach ($document->lines as $line) {
            $selection = $selections[$line->id] ?? [];
            $account = trim((string) ($selection['account'] ?? $line->xero_code_snapshot)) ?: $fallbackCode;
            if ($account === '' || ! $accounts->has($account)) {
                $message = $account === ''
                    ? "No Xero account is mapped to \"{$line->description_snapshot}\". Select an active account."
                    : "Xero account {$account} for \"{$line->description_snapshot}\" is unavailable in the connected organisation. Select an active account.";

                throw ValidationException::withMessages(["lines.{$line->id}.account" => $message]);
            }
            $rate = (float) $line->vat_rate;
            $matchingTaxes = $taxes->filter(fn ($tax) => abs((float) ($tax['EffectiveRate'] ?? $tax['DisplayTaxRate'] ?? -1) - $rate) < 0.001);
            if ($matchingTaxes->isEmpty()) {
                throw ValidationException::withMessages([
                    "lines.{$line->id}.tax_type" => "The connected Xero organisation has no active VAT rate of {$line->vat_rate}% for \"{$line->description_snapshot}\". Check the connected organisation or its tax rates.",
                ]);
            }

            $defaultTax = $accounts[$account]['TaxType'] ?? '';
            $taxType = trim((string) ($selection['tax_type'] ?? ''));
            if ($taxType === '') {
                $taxType = match (true) {
                    $matchingTaxes->has($defaultTax) => $defaultTax,
                    $rate === 0.0 && $matchingTaxes->has('NONE') => 'NONE',
                    $matchingTaxes->count() === 1 => (string) $matchingTaxes->keys()->first(),
                    default => '',
                };
            }
            if (! $matchingTaxes->has($taxType)) {
                throw ValidationException::withMessages([
                    "lines.{$line->id}.tax_type" => "Select a Xero VAT rate of {$line->vat_rate}% for \"{$line->description_snapshot}\".",
                ]);
            }
            $net += DecimalMoney::cents($line->net_amount);
            $vat += DecimalMoney::cents($line->vat_amount);
            $tracking = $this->tracking($selection['tracking'] ?? $trackingDefaults, $trackingCatalogue);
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
        $payable = $document->direction === FinancialDocumentDirection::Payable;
        $record = ['Type' => ($payable ? 'ACCPAY' : 'ACCREC').($credit ? 'CREDIT' : ''),
            'Contact' => ['ContactID' => $contactId], 'Date' => $document->document_date->toDateString(), 'CurrencyCode' => $document->currency,
            'LineAmountTypes' => 'Exclusive', 'Status' => 'SUBMITTED', 'LineItems' => $items,
            $credit ? 'CreditNoteNumber' : 'InvoiceNumber' => ($payable ? $document->reference : null) ?: $document->label()];
        if (! $payable) {
            $record['Reference'] = $document->reference ?: $document->label();
        }
        if (! $credit) {
            $record['DueDate'] = $document->document_date->toDateString();
        }

        return ['endpoint' => $endpoint, 'payload' => [$endpoint => [$record]]];
    }

    public function documentContactId(FinancialDocument $document): string
    {
        $jobId = match ($document->source_type) {
            'job_card' => $document->source_id,
            'job_card_credit_note' => JobCardCreditNote::query()->forDealer($document->dealer_id)->whereKey($document->source_id)->value('job_card_id'),
            default => null,
        };
        if (! $document->counterparty_id && $jobId) {
            $partnerId = JobCard::query()->forDealer($document->dealer_id)->whereKey($jobId)->value('warranty_partner_id');
            $partner = PaymentPartner::query()->forDealer($document->dealer_id)->where('supports_warranty_claims', true)->find($partnerId);

            return $this->requireContactId($partner?->xero_contact_id, 'Link the warranty partner to Xero before sending this document.');
        }
        $contact = Contact::query()->forDealer($document->dealer_id)->find($document->counterparty_id);

        return $this->linkedContactId($contact, $document->dealer_id);
    }

    private function linkedContactId(?Contact $contact, int $dealerId): string
    {
        $id = $this->requireContactId($contact?->xero_id);
        $tenant = $this->client->connection($dealerId)['tenant_id'];
        if (XeroSync::query()->forDealer($dealerId)->where('entity_type', 'contact')->where('entity_id', $contact->id)
            ->where('tenant_id', '!=', $tenant)->exists()) {
            $this->invalid('Link this contact to its match in the current Xero organisation before sending the document.');
        }

        return $id;
    }

    private function documentTracking(FinancialDocument $document): array
    {
        $dealerId = $document->dealer_id;
        $sourceId = $document->source_id;

        return match ($document->source_type) {
            'vehicle_purchase' => Vehicle::query()->forDealer($dealerId)->with('extra')->find(
                VehiclePurchaseBill::query()->forDealer($dealerId)->whereKey($sourceId)->value('vehicle_id')
            )?->extra?->xero_tracking ?? [],
            'vehicle_sale' => Sale::query()->forDealer($dealerId)->with('extra')->find($sourceId)?->extra?->xero_tracking ?? [],
            'job_card' => JobCard::query()->forDealer($dealerId)->with('extra')->find($sourceId)?->extra?->xero_tracking ?? [],
            'part_sale' => PartSale::query()->forDealer($dealerId)->find($sourceId)?->xero_tracking ?? [],
            'part_purchase' => PartPurchase::query()->forDealer($dealerId)->find($sourceId)?->xero_tracking ?? [],
            'overhead' => OverheadTransaction::query()->forDealer($dealerId)->find($sourceId)?->xero_tracking ?? [],
            default => [],
        };
    }

    private function trackingDefaults(array $saved, array $catalogue): array
    {
        $defaults = [];
        foreach ($saved as $row) {
            $categoryId = $row['tracking_category_id'] ?? $row['categoryId'] ?? null;
            $optionId = $row['tracking_option_id'] ?? $row['optionId'] ?? null;
            $category = collect($catalogue)->firstWhere($categoryId ? 'id' : 'name', $categoryId ?: ($row['name'] ?? null));
            $option = collect($category['options'] ?? [])->firstWhere($optionId ? 'id' : 'name', $optionId ?: ($row['option'] ?? null));
            if (! $category || ! $option) {
                $this->invalid('A saved Xero tracking option is unavailable. Review the tracking settings before sending.');
            }
            $defaults[$category['id']] = $option['id'];
        }

        return $defaults;
    }

    private function fallbackCode(FinancialDocument $document): string
    {
        $name = match ($document->source_type) {
            'part_sale' => 'intXeroPartSaleCounterCode',
            'part_purchase' => 'intXeroPartPurchaseCode',
            'overhead' => 'intXeroOverheadTransactionCode',
            default => null,
        };

        return $name === null ? '' : trim((string) Integration::query()->forDealer($document->dealer_id)->where('name', $name)->value('value'));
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

    private function requireContactId(?string $id, string $message = 'Link this contact to a Xero ContactID first.'): string
    {
        if (! Str::isUuid($id ?? '') || $id === '00000000-0000-0000-0000-000000000000') {
            $this->invalid($message);
        }

        return $id;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['xero' => $message]);
    }
}
