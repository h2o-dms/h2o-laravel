<?php

namespace App\Overheads;

use App\Costs\SaveAppliedVehicleCost;
use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\AppliedCost;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\OverheadTransaction;
use App\Models\OverheadTransactionLine;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Parts\DecimalQuantity;
use App\Sales\Financials\DecimalMoney;
use App\Sales\Financials\RecalculateVehicleSaleFinancials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PostOverheadTransaction
{
    public function __construct(
        private DealerDocumentNumber $numbers,
        private FinancialDocumentRegistrar $documents,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, User $actor): OverheadTransaction
    {
        return DB::transaction(function () use ($data, $actor): OverheadTransaction {
            $dealerId = (int) $actor->dealer_id;
            $xeroCode = Integration::query()->forDealer($dealerId)->where('name', 'intXeroOverheadTransactionCode')->value('value');
            $type = FinancialDocumentType::from($data['type']);
            $isSale = ($data['transaction_type'] ?? 'purchase') === 'sales';
            $family = $isSale
                ? ($type === FinancialDocumentType::CreditNote ? FinancialDocumentFamily::CreditNote : FinancialDocumentFamily::Invoice)
                : ($type === FinancialDocumentType::CreditNote ? FinancialDocumentFamily::SupplierCreditNote : FinancialDocumentFamily::SupplierInvoice);
            $dealer = Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            $supplier = Contact::query()
                ->where('dealer_id', $dealerId)
                ->whereIn('status', ['active', 'contact'])
                ->whereIn('type', [$isSale ? 'customer' : 'supplier', 'both'])
                ->lockForUpdate()
                ->findOrFail($data['supplier_id']);
            $creditedTransaction = $this->creditedTransaction($data, $dealerId, $type, $supplier);
            $resolvedLines = $this->resolveLines($data['lines'], $dealerId, $type, $creditedTransaction);
            $number = $this->numbers->next($dealerId, $family->value);

            $transaction = OverheadTransaction::query()->create([
                'document_type' => $type,
                'transaction_type' => $isSale ? 'sales' : 'purchase',
                'number' => $number,
                'credited_transaction_id' => $creditedTransaction?->getKey(),
                'date' => $data['document_date'],
                'added_by' => $actor->name,
                'contact_id' => $supplier->getKey(),
                'contact_name' => $this->supplierName($supplier),
                'contact_address_snapshot' => $supplier->address ?? [],
                'contact_email_snapshot' => $supplier->email ?: null,
                'contact_phone_snapshot' => $supplier->phone_number ?: $supplier->mobile,
                'dealer_id' => $dealerId,
                'xero_id' => null,
                'reference' => $data['reference'],
                'status' => 'posted',
                'xero_tracking' => $data['xero_tracking'] ?? [],
                'net_total' => '0.00',
                'vat_total' => '0.00',
                'gross_total' => '0.00',
                'xero_sync_status' => 'not_synced',
                'posted_at' => now('UTC'),
                'posted_by_user_id' => $actor->getKey(),
                'update_date' => now('UTC'),
            ]);

            $netTotal = 0;
            $vatTotal = 0;

            foreach ($resolvedLines as $resolved) {
                $lineData = $resolved['data'];
                $cost = $resolved['cost'];
                $sourceLine = $resolved['source_line'];
                $quantity = DecimalQuantity::thousandths((string) $lineData['quantity']);
                $unitNet = $sourceLine
                    ? DecimalMoney::cents((string) $sourceLine->amount)
                    : DecimalMoney::cents((string) $lineData['unit_amount_net']);
                $vatRate = $sourceLine
                    ? DecimalMoney::rateBasisPoints((string) $sourceLine->vat_rate)
                    : DecimalMoney::rateBasisPoints((string) $resolved['vat_type']->rate);
                $lineNet = $this->multiplyMoneyByQuantity($unitNet, $quantity);
                $lineVat = DecimalMoney::percentage($lineNet, $vatRate);

                $transaction->lines()->create([
                    'credited_transaction_line_id' => $sourceLine?->getKey(),
                    'overhead_name' => $sourceLine?->overhead_name ?: $cost->name,
                    'description' => $sourceLine?->description ?: ($lineData['description'] ?: null),
                    'qty' => DecimalQuantity::decimal($quantity),
                    'overhead_id' => $cost->getKey(),
                    'amount' => DecimalMoney::decimal($unitNet),
                    'vat_rate' => DecimalMoney::decimal($vatRate),
                    'vat_type_id' => $sourceLine?->vat_type_id ?: $resolved['vat_type']?->getKey(),
                    'total' => DecimalMoney::decimal($lineNet),
                    'net_amount' => DecimalMoney::decimal($lineNet),
                    'vat_amount' => DecimalMoney::decimal($lineVat),
                    'gross_amount' => DecimalMoney::decimal($lineNet + $lineVat),
                    'xero_code' => $sourceLine?->xero_code ?: ($cost->xero_code ?: $xeroCode),
                ]);

                $netTotal += $lineNet;
                $vatTotal += $lineVat;
            }

            $transaction->update([
                'net_total' => DecimalMoney::decimal($netTotal),
                'vat_total' => DecimalMoney::decimal($vatTotal),
                'gross_total' => DecimalMoney::decimal($netTotal + $vatTotal),
            ]);
            $transaction->load('lines');

            $this->documents->register($transaction, 'overhead', [
                'family' => $family,
                'direction' => $isSale ? FinancialDocumentDirection::Receivable : FinancialDocumentDirection::Payable,
                'type' => $type,
                'number' => $number,
                'date' => $data['document_date'],
                'contact' => $supplier,
                'name' => $transaction->contact_name,
                'address' => $transaction->contact_address_snapshot,
                'email' => $transaction->contact_email_snapshot,
                'phone' => $transaction->contact_phone_snapshot,
                'reference' => $transaction->reference,
                'currency' => $dealer->currency ?: 'EUR',
                'net' => $transaction->net_total,
                'vat' => $transaction->vat_total,
                'gross' => $transaction->gross_total,
                'credited_document_id' => $creditedTransaction?->financial_document_id,
                'lines' => $transaction->lines->map(fn (OverheadTransactionLine $line): array => [
                    'source_type' => 'overhead_line',
                    'source_id' => (int) $line->getKey(),
                    'credited_source_type' => $line->credited_transaction_line_id ? 'overhead_line' : null,
                    'credited_source_id' => $line->credited_transaction_line_id,
                    'item_id' => (int) $line->overhead_id,
                    'item_type' => 'cost',
                    'description' => trim($line->overhead_name.' '.($line->description ?? '')),
                    'quantity' => $line->qty,
                    'unit_net' => $line->amount,
                    'vat_rate' => $line->vat_rate,
                    'net' => $line->net_amount,
                    'vat' => $line->vat_amount,
                    'gross' => $line->gross_amount,
                    'xero_code' => $line->xero_code,
                ])->all(),
            ], $actor);

            $this->allocateVehicles($transaction, $data['vehicle_allocations'] ?? [], $actor);

            return $transaction->load([
                'contact', 'creditedTransaction', 'documents.createdBy:id,name',
                'financialDocument', 'lines.overhead', 'postedBy:id,name',
            ]);
        }, 3);
    }

    private function allocateVehicles(OverheadTransaction $transaction, array $allocations, User $actor): void
    {
        if ($allocations === []) {
            return;
        }
        if ($transaction->document_type !== FinancialDocumentType::Invoice) {
            throw ValidationException::withMessages(['vehicle_allocations' => 'Vehicle allocations are available when posting an overhead invoice.']);
        }
        $net = $vat = 0;
        $resolved = [];
        foreach ($allocations as $index => $allocation) {
            $vehicle = Vehicle::query()->forDealer($actor->dealer_id)->lockForUpdate()->findOrFail($allocation['vehicle_id']);
            Gate::forUser($actor)->authorize('create', [AppliedCost::class, $vehicle]);
            $cost = Cost::query()->forDealer($actor->dealer_id)->where('status', 'active')
                ->whereIn('category_key', ['service_aftersales', 'reconditioning', 'administration'])->lockForUpdate()->findOrFail($allocation['cost_id']);
            $rate = VatType::query()->forDealer($actor->dealer_id)->whereIn('type', ['overheads', 'transactions'])->where('status', 'active')
                ->lockForUpdate()->findOrFail($allocation['vat_type_id']);
            $amount = DecimalMoney::cents((string) $allocation['net_amount']);
            $net += $amount;
            $vat += DecimalMoney::percentage($amount, DecimalMoney::rateBasisPoints((string) $rate->rate));
            $resolved[] = [$vehicle, $cost, $rate, $allocation];
        }
        if ($net !== DecimalMoney::cents($transaction->net_total) || $vat !== DecimalMoney::cents($transaction->vat_total)) {
            throw ValidationException::withMessages(['vehicle_allocations' => 'Vehicle allocations must match both the overhead net total and its total including VAT.']);
        }
        foreach ($resolved as [$vehicle, $cost, $rate, $allocation]) {
            app(SaveAppliedVehicleCost::class)->handle(
                vehicle: $vehicle, cost: $cost, user: $actor, netAmount: ($transaction->transaction_type === 'sales' ? '-' : '').(string) $allocation['net_amount'],
                dateApplied: $transaction->date->toDateString(),
                description: mb_substr('Transaction #'.$transaction->number.' - '.$transaction->reference, 0, 255), vatOverride: $rate,
            )->update(['source_type' => 'transaction', 'source_id' => $transaction->getKey()]);
        }
        foreach (collect($resolved)->map(fn ($row) => $row[0])->unique('id') as $vehicle) {
            app(RecalculateVehicleSaleFinancials::class)->handle($vehicle);
        }
    }

    private function creditedTransaction(
        array $data,
        int $dealerId,
        FinancialDocumentType $type,
        Contact $supplier,
    ): ?OverheadTransaction {
        if ($type !== FinancialDocumentType::CreditNote) {
            return null;
        }

        $source = OverheadTransaction::query()
            ->forDealer($dealerId)
            ->where('document_type', FinancialDocumentType::Invoice->value)
            ->where('status', 'posted')
            ->where('contact_id', $supplier->getKey())->where('transaction_type', $data['transaction_type'] ?? 'purchase')
            ->lockForUpdate()
            ->find($data['credited_transaction_id'] ?? null);

        if ($source === null) {
            throw ValidationException::withMessages([
                'credited_transaction_id' => 'Select a posted overhead invoice for this supplier.',
            ]);
        }

        return $source;
    }

    private function resolveLines(
        array $lines,
        int $dealerId,
        FinancialDocumentType $type,
        ?OverheadTransaction $creditedTransaction,
    ): array {
        $costs = Cost::query()
            ->forDealer($dealerId)
            ->whereIn('category_key', ['overhead', 'transactions'])
            ->when(
                $type === FinancialDocumentType::Invoice,
                fn ($query) => $query->where('status', 'active'),
            )
            ->whereIn('id', collect($lines)->pluck('overhead_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $vatTypes = VatType::query()
            ->forDealer($dealerId)
            ->whereIn('type', ['overheads', 'transactions'])
            ->where('status', 'active')
            ->whereIn('id', collect($lines)->pluck('vat_type_id')->filter())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $sourceLines = $type === FinancialDocumentType::CreditNote
            ? OverheadTransactionLine::query()
                ->where('transaction_id', $creditedTransaction?->getKey())
                ->whereIn('id', collect($lines)->pluck('credited_transaction_line_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id')
            : collect();
        $resolved = [];

        foreach ($lines as $index => $lineData) {
            $cost = $costs->get((int) ($lineData['overhead_id'] ?? 0));
            $sourceLine = $sourceLines->get((int) ($lineData['credited_transaction_line_id'] ?? 0));
            $vatType = $sourceLine
                ? ($sourceLine->vat_type_id ? VatType::query()->find($sourceLine->vat_type_id) : null)
                : $vatTypes->get((int) ($lineData['vat_type_id'] ?? 0));

            if ($cost === null || ($type === FinancialDocumentType::Invoice && $vatType === null)) {
                throw ValidationException::withMessages([
                    "lines.{$index}.overhead_id" => 'The selected overhead cost or VAT rate is invalid.',
                ]);
            }

            if ($type === FinancialDocumentType::CreditNote
                && ($sourceLine === null || (int) $sourceLine->overhead_id !== (int) $cost->getKey())) {
                throw ValidationException::withMessages([
                    "lines.{$index}.credited_transaction_line_id" => 'The source line does not belong to this overhead invoice.',
                ]);
            }

            $resolved[] = [
                'data' => $lineData,
                'cost' => $cost,
                'vat_type' => $vatType,
                'source_line' => $sourceLine,
            ];
        }

        if ($type === FinancialDocumentType::CreditNote) {
            $this->assertCreditAvailability($resolved, $dealerId);
        }

        return $resolved;
    }

    private function assertCreditAvailability(array $resolved, int $dealerId): void
    {
        $requested = [];

        foreach ($resolved as $line) {
            $sourceLineId = (int) $line['source_line']?->getKey();
            $requested[$sourceLineId] = ($requested[$sourceLineId] ?? 0)
                + DecimalQuantity::thousandths((string) $line['data']['quantity']);
        }

        $credited = OverheadTransactionLine::query()
            ->whereIn('credited_transaction_line_id', array_keys($requested))
            ->whereHas('transaction', fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('document_type', FinancialDocumentType::CreditNote->value)
                ->where('status', 'posted'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['credited_transaction_line_id', 'qty'])
            ->groupBy('credited_transaction_line_id')
            ->map(fn ($lines): int => $lines->sum(
                static fn (OverheadTransactionLine $line): int => DecimalQuantity::thousandths($line->qty),
            ));

        foreach ($resolved as $index => $line) {
            $sourceLineId = (int) $line['source_line']?->getKey();
            $sourceQuantity = abs(DecimalQuantity::thousandths($line['source_line']->qty));

            if ($requested[$sourceLineId] <= $sourceQuantity - ($credited->get($sourceLineId) ?? 0)) {
                continue;
            }

            throw ValidationException::withMessages([
                "lines.{$index}.quantity" => 'The credit quantity exceeds the uncredited quantity on the overhead invoice.',
            ]);
        }
    }

    private function multiplyMoneyByQuantity(int $unitCents, int $quantityThousandths): int
    {
        return intdiv(($unitCents * $quantityThousandths) + 500, 1000);
    }

    private function supplierName(Contact $supplier): string
    {
        $company = trim((string) $supplier->name);

        if ($company !== '') {
            return $company;
        }

        $person = trim(implode(' ', array_filter([$supplier->first_name, $supplier->last_name])));

        return $person !== '' ? $person : "Supplier #{$supplier->getKey()}";
    }
}
