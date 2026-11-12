<?php

namespace App\Parts\Purchases;

use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PartPurchase;
use App\Models\PartPurchaseLine;
use App\Models\User;
use App\Parts\DecimalQuantity;
use App\Parts\PartInventoryLedger;
use App\Parts\PartMovementType;
use App\Sales\Financials\DecimalMoney;
use App\Sales\Financials\MoneyBreakdown;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PostPartPurchase
{
    public function __construct(
        private PartInventoryLedger $inventory,
        private DealerDocumentNumber $numbers,
        private FinancialDocumentRegistrar $documents,
        private ResolveImportedPurchaseParts $importedParts,
    ) {}

    /**
     * @param array{
     *     type:string,
     *     supplier_id:int,
     *     supplier_reference:string,
     *     document_date:string,
     *     credited_purchase_id?:int|null,
     *     xero_tracking?:array<int, mixed>,
     *     lines:array<int, array{
     *         part_id?:int|null,
     *         new_part?:array{code:string,name:string,retail_vat:string,service_vat:string}|null,
     *         retail_price?:string|null,
     *         qty:string,
     *         unit_cost_net:string,
     *         vat_rate:string,
     *         additional_description?:string|null,
     *         credited_purchase_line_id?:int|null
     *     }>
     * } $data
     */
    public function handle(array $data, User $actor): PartPurchase
    {
        return DB::transaction(function () use ($data, $actor): PartPurchase {
            $dealerId = (int) $actor->dealer_id;
            $type = PartPurchaseType::from($data['type']);
            $dealer = Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            if (! $dealer->activePeriodContains($data['document_date'])) {
                throw ValidationException::withMessages(['document_date' => 'The document date must be within the dealer active accounting period.']);
            }

            $data['lines'] = $this->importedParts->handle($data['lines'], $type, $actor);
            $family = $type === PartPurchaseType::CreditNote
                ? FinancialDocumentFamily::SupplierCreditNote
                : FinancialDocumentFamily::SupplierInvoice;
            $number = $this->numbers->next($dealerId, $family->value);
            $supplier = Contact::query()
                ->where('dealer_id', $dealerId)
                ->whereIn('status', ['active', 'contact'])
                ->whereIn('type', ['supplier', 'both'])
                ->lockForUpdate()
                ->findOrFail($data['supplier_id']);
            $creditedPurchase = $this->creditedPurchase($data, $dealerId, $type, $supplier);
            $resolvedLines = $this->resolveLines(
                $data['lines'],
                $dealerId,
                $type,
                $creditedPurchase,
            );

            $purchase = PartPurchase::query()->create([
                'document_date' => $data['document_date'],
                'added_by' => $actor->name,
                'supplier_id' => $supplier->getKey(),
                'supplier_name_snapshot' => $this->supplierName($supplier),
                'supplier_address_snapshot' => $supplier->address ?? [],
                'supplier_email_snapshot' => $supplier->email ?: null,
                'supplier_phone_snapshot' => $supplier->phone_number ?: $supplier->mobile,
                'dealer_id' => $dealerId,
                'xero_id' => null,
                'legacy_xero_reference' => null,
                'supplier_reference' => $data['supplier_reference'],
                'type' => $type,
                'number' => $number,
                'status' => 'posted',
                'credited_purchase_id' => $creditedPurchase?->getKey(),
                'xero_tracking' => $data['xero_tracking'] ?? [],
                'legacy_updated_at' => null,
                'net_total' => '0.00',
                'vat_total' => '0.00',
                'gross_total' => '0.00',
                'posted_at' => now('UTC'),
                'posted_by_user_id' => $actor->getKey(),
            ]);

            $netTotal = 0;
            $vatTotal = 0;

            foreach ($resolvedLines as $index => $resolvedLine) {
                $lineData = $resolvedLine['data'];
                $part = $resolvedLine['part'];
                $quantity = $resolvedLine['quantity'];
                $creditedLineId = $resolvedLine['credited_line_id'];
                $unitNet = DecimalMoney::cents($lineData['unit_cost_net']);
                $vatRate = DecimalMoney::rateBasisPoints($lineData['vat_rate']);
                $lineNet = $this->multiplyMoneyByQuantity($unitNet, $quantity);
                $lineVat = DecimalMoney::percentage($lineNet, $vatRate);
                $unitVat = DecimalMoney::percentage($unitNet, $vatRate);

                $line = $purchase->lines()->create([
                    'part_id' => $part->getKey(),
                    'credited_purchase_line_id' => $creditedLineId,
                    'part_code_snapshot' => $part->code,
                    'description_snapshot' => $part->name,
                    'additional_description_snapshot' => $lineData['additional_description'] ?: $part->name,
                    'bin_number_snapshot' => $part->extra?->bin_number,
                    'qty' => DecimalQuantity::decimal($quantity),
                    'unit_cost_net' => DecimalMoney::decimal($unitNet),
                    'vat_rate' => DecimalMoney::decimal($vatRate),
                    'net_amount' => DecimalMoney::decimal($lineNet),
                    'vat_amount' => DecimalMoney::decimal($lineVat),
                    'gross_amount' => DecimalMoney::decimal($lineNet + $lineVat),
                    'xero_code_snapshot' => $part->extra?->xero_p_code,
                ]);

                $movementQuantity = $type === PartPurchaseType::CreditNote
                    ? DecimalQuantity::decimal(-$quantity)
                    : DecimalQuantity::decimal($quantity);

                if ($type === PartPurchaseType::Invoice) {
                    $this->updateLastCost($part, $unitNet);
                }

                try {
                    $this->inventory->post(
                        part: $part,
                        type: $type === PartPurchaseType::CreditNote
                            ? PartMovementType::SupplierReturn
                            : PartMovementType::SupplierReceipt,
                        quantity: $movementQuantity,
                        idempotencyKey: "part-purchase-line:{$line->getKey()}",
                        occurredAt: CarbonImmutable::parse($data['document_date'], 'UTC')->startOfDay(),
                        unitCost: new MoneyBreakdown(
                            DecimalMoney::decimal($unitNet),
                            DecimalMoney::decimal($unitVat),
                            DecimalMoney::decimal($unitNet + $unitVat),
                        ),
                        unitCostVatRate: DecimalMoney::decimal($vatRate),
                        sourceType: $type === PartPurchaseType::CreditNote
                            ? 'part_supplier_credit_note'
                            : 'part_purchase',
                        sourceId: (int) $purchase->getKey(),
                        sourceLineId: (int) $line->getKey(),
                        postedBy: $actor,
                        notes: $type->label().' '.$data['supplier_reference'],
                    );
                } catch (DomainException $exception) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.qty" => $exception->getMessage(),
                    ]);
                }

                if ($type === PartPurchaseType::Invoice) {
                    $part->update(['last_supplier_id' => $supplier->getKey()]);
                }

                $netTotal += $lineNet;
                $vatTotal += $lineVat;
            }

            $purchase->update([
                'net_total' => DecimalMoney::decimal($netTotal),
                'vat_total' => DecimalMoney::decimal($vatTotal),
                'gross_total' => DecimalMoney::decimal($netTotal + $vatTotal),
            ]);

            $purchase->load('lines');
            $this->documents->register($purchase, 'part_purchase', [
                'family' => $family,
                'direction' => FinancialDocumentDirection::Payable,
                'type' => $type === PartPurchaseType::CreditNote
                    ? FinancialDocumentType::CreditNote
                    : FinancialDocumentType::Invoice,
                'number' => $number,
                'date' => $data['document_date'],
                'contact' => $supplier,
                'name' => $purchase->supplier_name_snapshot,
                'address' => $purchase->supplier_address_snapshot,
                'email' => $purchase->supplier_email_snapshot,
                'phone' => $purchase->supplier_phone_snapshot,
                'reference' => $purchase->supplier_reference,
                'currency' => $dealer->currency ?: 'EUR',
                'net' => $purchase->net_total,
                'vat' => $purchase->vat_total,
                'gross' => $purchase->gross_total,
                'credited_document_id' => $creditedPurchase?->financial_document_id,
                'lines' => $purchase->lines->map(fn (PartPurchaseLine $line): array => [
                    'source_type' => 'part_purchase_line',
                    'source_id' => (int) $line->getKey(),
                    'credited_source_type' => $line->credited_purchase_line_id ? 'part_purchase_line' : null,
                    'credited_source_id' => $line->credited_purchase_line_id,
                    'item_id' => (int) $line->part_id,
                    'item_type' => 'part',
                    'code' => $line->part_code_snapshot,
                    'description' => trim($line->description_snapshot.' '.($line->additional_description_snapshot ?? '')),
                    'quantity' => $line->qty,
                    'unit_net' => $line->unit_cost_net,
                    'vat_rate' => $line->vat_rate,
                    'net' => $line->net_amount,
                    'vat' => $line->vat_amount,
                    'gross' => $line->gross_amount,
                    'xero_code' => $line->xero_code_snapshot,
                ])->all(),
            ], $actor);

            return $purchase->load(['financialDocument', 'lines.part', 'supplier', 'postedBy']);
        }, 3);
    }

    private function creditedPurchase(
        array $data,
        int $dealerId,
        PartPurchaseType $type,
        Contact $supplier,
    ): ?PartPurchase {
        if ($type !== PartPurchaseType::CreditNote) {
            return null;
        }

        $source = PartPurchase::query()
            ->forDealer($dealerId)
            ->where('type', PartPurchaseType::Invoice->value)
            ->where('status', 'posted')
            ->where('supplier_id', $supplier->getKey())
            ->lockForUpdate()
            ->find($data['credited_purchase_id'] ?? null);

        if ($source === null) {
            throw ValidationException::withMessages([
                'credited_purchase_id' => 'Select a posted supplier invoice for this supplier.',
            ]);
        }

        return $source;
    }

    private function resolveLines(
        array $lines,
        int $dealerId,
        PartPurchaseType $type,
        ?PartPurchase $creditedPurchase,
    ): array {
        $partIds = collect($lines)
            ->map(static fn (array $line): int => (int) ($line['part_id'] ?? 0))
            ->unique()
            ->sort()
            ->values();
        $parts = Part::query()
            ->forDealer($dealerId)
            ->where('status', 'active')
            ->whereIn('id', $partIds)
            ->with('extra')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $resolved = [];

        foreach ($lines as $index => $lineData) {
            $part = $parts->get((int) ($lineData['part_id'] ?? 0));

            if ($part === null) {
                throw ValidationException::withMessages([
                    "lines.{$index}.part_id" => 'The selected part is invalid.',
                ]);
            }

            $resolved[$index] = [
                'data' => $lineData,
                'part' => $part,
                'quantity' => DecimalQuantity::thousandths($lineData['qty']),
                'credited_line_id' => null,
            ];
        }

        if ($type !== PartPurchaseType::CreditNote) {
            return $resolved;
        }

        $sourceLineIds = collect($lines)
            ->map(static fn (array $line): int => (int) ($line['credited_purchase_line_id'] ?? 0))
            ->filter()
            ->unique()
            ->sort()
            ->values();
        $sourceLines = PartPurchaseLine::query()
            ->where('purchase_id', $creditedPurchase?->getKey())
            ->whereIn('id', $sourceLineIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $requestedBySourceLine = [];
        $indexesBySourceLine = [];

        foreach ($resolved as $index => &$resolvedLine) {
            $sourceLineId = (int) ($resolvedLine['data']['credited_purchase_line_id'] ?? 0);
            $sourceLine = $sourceLines->get($sourceLineId);

            if ($sourceLine === null
                || (int) $sourceLine->part_id !== (int) $resolvedLine['part']->getKey()) {
                throw ValidationException::withMessages([
                    "lines.{$index}.credited_purchase_line_id" => 'The selected source line does not belong to this supplier invoice.',
                ]);
            }

            $resolvedLine['credited_line_id'] = (int) $sourceLine->getKey();
            $requestedBySourceLine[$sourceLineId] = ($requestedBySourceLine[$sourceLineId] ?? 0)
                + $resolvedLine['quantity'];
            $indexesBySourceLine[$sourceLineId][] = $index;
        }
        unset($resolvedLine);

        $alreadyCredited = PartPurchaseLine::query()
            ->whereIn('credited_purchase_line_id', array_keys($requestedBySourceLine))
            ->whereHas('purchase', fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('type', PartPurchaseType::CreditNote->value)
                ->where('status', 'posted'))
            ->get(['credited_purchase_line_id', 'qty'])
            ->groupBy('credited_purchase_line_id')
            ->map(fn ($creditLines): int => $creditLines->sum(
                static fn (PartPurchaseLine $line): int => DecimalQuantity::thousandths($line->qty),
            ));

        foreach ($requestedBySourceLine as $sourceLineId => $requested) {
            $sourceQuantity = abs(DecimalQuantity::thousandths($sourceLines->get($sourceLineId)->qty));
            $remaining = $sourceQuantity - ($alreadyCredited->get($sourceLineId) ?? 0);

            if ($requested > $remaining) {
                $index = $indexesBySourceLine[$sourceLineId][0];

                throw ValidationException::withMessages([
                    "lines.{$index}.qty" => 'The credit quantity exceeds the uncredited quantity on the supplier invoice.',
                ]);
            }
        }

        return $resolved;
    }

    private function multiplyMoneyByQuantity(int $unitCents, int $quantityThousandths): int
    {
        return intdiv(($unitCents * $quantityThousandths) + 500, 1000);
    }

    private function updateLastCost(Part $part, int $unitNet): void
    {
        $extra = $part->extra ?? new PartExtra([
            'id' => $part->getKey(),
            'stock' => 0,
            'price' => '0.00',
            'retail_price' => '0.00',
            'retail_vat' => '23.00',
            'service_vat' => '13.50',
            'custom' => [],
        ]);

        $extra->cost_price = DecimalMoney::decimal($unitNet);
        $extra->save();
    }

    private function supplierName(Contact $supplier): string
    {
        $company = trim((string) $supplier->name);

        if ($company !== '') {
            return $company;
        }

        $person = trim(implode(' ', array_filter([
            $supplier->first_name,
            $supplier->last_name,
        ])));

        return $person !== '' ? $person : "Supplier #{$supplier->getKey()}";
    }
}
