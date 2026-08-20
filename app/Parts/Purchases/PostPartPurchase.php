<?php

namespace App\Parts\Purchases;

use App\Models\Contact;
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
    public function __construct(private PartInventoryLedger $inventory) {}

    /**
     * @param array{
     *     type:string,
     *     supplier_id:int,
     *     supplier_reference:string,
     *     document_date:string,
     *     credited_purchase_id?:int|null,
     *     xero_tracking?:array<int, mixed>,
     *     lines:array<int, array{
     *         part_id:int,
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
            $supplier = Contact::query()
                ->where('dealer_id', $dealerId)
                ->whereIn('status', ['active', 'contact'])
                ->lockForUpdate()
                ->findOrFail($data['supplier_id']);
            $creditedPurchase = $this->creditedPurchase($data, $dealerId, $type, $supplier);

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

            foreach ($data['lines'] as $index => $lineData) {
                $part = Part::query()
                    ->forDealer($dealerId)
                    ->where('status', 'active')
                    ->with('extra')
                    ->lockForUpdate()
                    ->findOrFail($lineData['part_id']);
                $quantity = DecimalQuantity::thousandths($lineData['qty']);
                $unitNet = DecimalMoney::cents($lineData['unit_cost_net']);
                $vatRate = DecimalMoney::rateBasisPoints($lineData['vat_rate']);
                $lineNet = $this->multiplyMoneyByQuantity($unitNet, $quantity);
                $lineVat = DecimalMoney::percentage($lineNet, $vatRate);
                $unitVat = DecimalMoney::percentage($unitNet, $vatRate);
                $creditedLineId = $this->validateCreditedLine(
                    $creditedPurchase,
                    $lineData['credited_purchase_line_id'] ?? null,
                    $part,
                    $quantity,
                    $index,
                );

                $line = $purchase->lines()->create([
                    'part_id' => $part->getKey(),
                    'credited_purchase_line_id' => $creditedLineId,
                    'part_code_snapshot' => $part->code,
                    'description_snapshot' => $part->name,
                    'additional_description_snapshot' => $lineData['additional_description'] ?: null,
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
                    $this->updateLastCost($part, $unitNet);
                }

                $netTotal += $lineNet;
                $vatTotal += $lineVat;
            }

            $purchase->update([
                'net_total' => DecimalMoney::decimal($netTotal),
                'vat_total' => DecimalMoney::decimal($vatTotal),
                'gross_total' => DecimalMoney::decimal($netTotal + $vatTotal),
            ]);

            return $purchase->load(['lines.part', 'supplier', 'postedBy']);
        }, 3);
    }

    /** @param array<string, mixed> $data */
    private function creditedPurchase(
        array $data,
        int $dealerId,
        PartPurchaseType $type,
        Contact $supplier,
    ): ?PartPurchase {
        $id = (int) ($data['credited_purchase_id'] ?? 0);

        if ($type !== PartPurchaseType::CreditNote || $id === 0) {
            return null;
        }

        return PartPurchase::query()
            ->forDealer($dealerId)
            ->where('type', PartPurchaseType::Invoice->value)
            ->where('status', 'posted')
            ->where('supplier_id', $supplier->getKey())
            ->lockForUpdate()
            ->findOrFail($id);
    }

    private function validateCreditedLine(
        ?PartPurchase $creditedPurchase,
        mixed $creditedLineId,
        Part $part,
        int $quantity,
        int $index,
    ): ?int {
        if ($creditedPurchase === null || ! $creditedLineId) {
            return null;
        }

        $sourceLine = PartPurchaseLine::query()
            ->where('purchase_id', $creditedPurchase->getKey())
            ->where('part_id', $part->getKey())
            ->lockForUpdate()
            ->find($creditedLineId);

        if ($sourceLine === null) {
            throw ValidationException::withMessages([
                "lines.{$index}.credited_purchase_line_id" => 'The selected source line does not belong to this supplier invoice.',
            ]);
        }

        $alreadyCredited = PartPurchaseLine::query()
            ->where('credited_purchase_line_id', $sourceLine->getKey())
            ->whereHas('purchase', fn ($query) => $query->where('status', 'posted'))
            ->sum('qty');
        $remaining = abs(DecimalQuantity::thousandths($sourceLine->qty))
            - DecimalQuantity::thousandths((string) $alreadyCredited);

        if ($quantity > $remaining) {
            throw ValidationException::withMessages([
                "lines.{$index}.qty" => 'The credit quantity exceeds the uncredited quantity on the supplier invoice.',
            ]);
        }

        return (int) $sourceLine->getKey();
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
