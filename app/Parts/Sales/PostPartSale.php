<?php

namespace App\Parts\Sales;

use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\PartSaleLine;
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

final class PostPartSale
{
    public function __construct(
        private PartInventoryLedger $inventory,
        private DealerDocumentNumber $numbers,
        private FinancialDocumentRegistrar $documents,
    ) {}

    /**
     * @param array{
     *     type:string,
     *     customer_id:int,
     *     document_date:string,
     *     reference?:string|null,
     *     credited_sale_id?:int|null,
     *     lines:array<int, array{
     *         part_id:int,
     *         quantity:string,
     *         unit_price_net?:string|null,
     *         discount_rate?:string|null,
     *         vat_rate?:string|null,
     *         additional_description?:string|null,
     *         credited_part_sale_line_id?:int|null
     *     }>
     * } $data
     */
    public function handle(array $data, User $actor): PartSale
    {
        return DB::transaction(function () use ($data, $actor): PartSale {
            $dealerId = (int) $actor->dealer_id;
            $type = PartSaleDocumentType::from($data['type']);
            if ($type === PartSaleDocumentType::CreditNote) {
                $sourceIds = array_column($data['lines'], 'credited_part_sale_line_id');
                if (count($sourceIds) !== count(array_unique($sourceIds))) {
                    throw ValidationException::withMessages(['lines' => 'Select each original invoice line only once.']);
                }
            }

            if ($type === PartSaleDocumentType::Quote) {
                throw ValidationException::withMessages([
                    'type' => 'Parts quotes use the quote workflow and cannot be posted as an invoice.',
                ]);
            }

            $dealer = Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            $customerQuery = Contact::query()
                ->where('dealer_id', $dealerId)
                ->whereIn('type', ['customer', 'both']);

            if ($type === PartSaleDocumentType::Invoice) {
                $customerQuery->whereIn('status', ['active', 'contact']);
            }

            $customer = $customerQuery->lockForUpdate()->findOrFail($data['customer_id']);
            $creditedSale = $this->creditedSale($data, $dealerId, $type, $customer);
            if ($type === PartSaleDocumentType::CreditNote) {
                $date = CarbonImmutable::parse($data['document_date'])->startOfDay();
                if (($dealer->active_period_start && $date->lt($dealer->active_period_start)) || ($dealer->active_period_end && $date->gt($dealer->active_period_end)) || $date->lt($creditedSale->document_date)) {
                    throw ValidationException::withMessages(['document_date' => 'The credit date must be within the active accounting period and on or after the invoice date.']);
                }
            }
            $number = $this->numbers->next($dealerId, $type->sequenceFamily());

            $sale = PartSale::query()->create([
                'document_type' => $type,
                'status' => 'posted',
                'number' => $number,
                'credited_sale_id' => $creditedSale?->getKey(),
                'document_date' => $data['document_date'],
                'legacy_header_total' => '0.00',
                'legacy_header_vat' => '0.00',
                'added_by' => $actor->name,
                'customer_id' => $customer->getKey(),
                'customer_name_snapshot' => $this->customerName($customer),
                'customer_address_snapshot' => $customer->address ?? [],
                'customer_email_snapshot' => $customer->email ?: null,
                'customer_phone_snapshot' => $customer->mobile ?: $customer->phone_number,
                'dealer_id' => $dealerId,
                'legacy_document_number' => null,
                'xero_id' => null,
                'legacy_xero_reference' => null,
                'reference' => ($data['reference'] ?? null) ?: ($creditedSale
                    ? 'Credit note for '.$this->documentLabel($creditedSale)
                    : null),
                'xero_tracking' => [],
                'net_total' => '0.00',
                'vat_total' => '0.00',
                'gross_total' => '0.00',
                'posted_at' => now('UTC'),
                'posted_by_user_id' => $actor->getKey(),
            ]);

            $netTotal = 0;
            $vatTotal = 0;
            $minimumBalance = DecimalQuantity::decimal(
                -max(0, (int) $dealer->part_sale_tolerance) * 1000,
            );

            foreach ($data['lines'] as $index => $lineData) {
                $partQuery = Part::query()
                    ->forDealer($dealerId)
                    ->with('extra');

                if ($type === PartSaleDocumentType::Invoice) {
                    $partQuery->where('status', 'active');
                }

                $part = $partQuery->lockForUpdate()->findOrFail($lineData['part_id']);
                $quantity = DecimalQuantity::thousandths($lineData['quantity']);

                $amounts = $type === PartSaleDocumentType::CreditNote
                    ? $this->creditAmounts($creditedSale, $lineData, $part, $quantity, $index)
                    : $this->invoiceAmounts($lineData, $quantity);

                if ($type === PartSaleDocumentType::Invoice) {
                    $amounts['unit_cost'] = DecimalMoney::cents(
                        (string) ($part->extra?->cost_price ?? '0'),
                    );
                }

                $description = $amounts['description'] ?? $part->name;

                $line = $sale->lines()->create([
                    'part_id' => $part->getKey(),
                    'credited_part_sale_line_id' => $amounts['credited_line_id'],
                    'quantity' => DecimalQuantity::decimal($quantity),
                    'unit_price_net' => DecimalMoney::decimal($amounts['unit_price']),
                    'unit_price_after_discount_net' => DecimalMoney::decimal($amounts['unit_after_discount']),
                    'legacy_vat_value' => DecimalMoney::decimal($amounts['vat']),
                    'legacy_net_amount' => DecimalMoney::decimal($amounts['net']),
                    'description_snapshot' => $description,
                    'part_code_snapshot' => $amounts['part_code'] ?? $part->code,
                    'discount_rate' => DecimalMoney::decimal($amounts['discount_rate']),
                    'discount_amount' => DecimalMoney::decimal($amounts['discount']),
                    'vat_rate' => DecimalMoney::decimal($amounts['vat_rate']),
                    'net_amount' => DecimalMoney::decimal($amounts['net']),
                    'vat_amount' => DecimalMoney::decimal($amounts['vat']),
                    'gross_amount' => DecimalMoney::decimal($amounts['net'] + $amounts['vat']),
                    'unit_cost_net_snapshot' => DecimalMoney::decimal($amounts['unit_cost']),
                    'additional_description_snapshot' => $type === PartSaleDocumentType::CreditNote
                        ? ($amounts['additional_description'] ?: $description)
                        : (($lineData['additional_description'] ?? null) ?: $description),
                    'xero_code_snapshot' => $type === PartSaleDocumentType::CreditNote
                        ? $amounts['xero_code']
                        : $part->extra?->xero_c_code,
                ]);

                $movementQuantity = $type === PartSaleDocumentType::CreditNote
                    ? DecimalQuantity::decimal($quantity)
                    : DecimalQuantity::decimal(-$quantity);
                $unitCost = new MoneyBreakdown(
                    DecimalMoney::decimal($amounts['unit_cost']),
                    '0.00',
                    DecimalMoney::decimal($amounts['unit_cost']),
                );

                try {
                    $this->inventory->post(
                        part: $part,
                        type: $type === PartSaleDocumentType::CreditNote
                            ? PartMovementType::CustomerReturn
                            : PartMovementType::RetailSale,
                        quantity: $movementQuantity,
                        idempotencyKey: "part-sale-line:{$line->getKey()}",
                        occurredAt: CarbonImmutable::parse($data['document_date'], 'UTC')->startOfDay(),
                        unitCost: $unitCost,
                        unitCostVatRate: '0.00',
                        sourceType: $type === PartSaleDocumentType::CreditNote
                            ? 'part_customer_credit_note'
                            : 'part_counter_sale',
                        sourceId: (int) $sale->getKey(),
                        sourceLineId: (int) $line->getKey(),
                        postedBy: $actor,
                        notes: $type->label().' '.$this->documentLabel($sale),
                        minimumBalance: $type === PartSaleDocumentType::Invoice
                            ? $minimumBalance
                            : '0.000',
                    );
                } catch (DomainException $exception) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.quantity" => $exception->getMessage(),
                    ]);
                }

                $netTotal += $amounts['net'];
                $vatTotal += $amounts['vat'];
            }

            $sale->update([
                'legacy_header_total' => DecimalMoney::decimal($netTotal),
                'legacy_header_vat' => DecimalMoney::decimal($vatTotal),
                'net_total' => DecimalMoney::decimal($netTotal),
                'vat_total' => DecimalMoney::decimal($vatTotal),
                'gross_total' => DecimalMoney::decimal($netTotal + $vatTotal),
            ]);

            $sale->load('lines');
            $family = $type === PartSaleDocumentType::CreditNote
                ? FinancialDocumentFamily::CreditNote
                : FinancialDocumentFamily::Invoice;
            $this->documents->register($sale, 'part_sale', [
                'family' => $family,
                'direction' => FinancialDocumentDirection::Receivable,
                'type' => $type === PartSaleDocumentType::CreditNote
                    ? FinancialDocumentType::CreditNote
                    : FinancialDocumentType::Invoice,
                'number' => $number,
                'date' => $data['document_date'],
                'contact' => $customer,
                'name' => $sale->customer_name_snapshot,
                'address' => $sale->customer_address_snapshot,
                'email' => $sale->customer_email_snapshot,
                'phone' => $sale->customer_phone_snapshot,
                'reference' => $sale->reference,
                'currency' => $dealer->currency ?: 'EUR',
                'net' => $sale->net_total,
                'vat' => $sale->vat_total,
                'gross' => $sale->gross_total,
                'credited_document_id' => $creditedSale?->financial_document_id,
                'lines' => $sale->lines->map(fn (PartSaleLine $line): array => [
                    'source_type' => 'part_sale_line',
                    'source_id' => (int) $line->getKey(),
                    'credited_source_type' => $line->credited_part_sale_line_id ? 'part_sale_line' : null,
                    'credited_source_id' => $line->credited_part_sale_line_id,
                    'item_id' => (int) $line->part_id,
                    'item_type' => 'part',
                    'code' => $line->part_code_snapshot,
                    'description' => trim($line->description_snapshot.' '.($line->additional_description_snapshot ?? '')),
                    'quantity' => $line->quantity,
                    'unit_net' => $line->unit_price_after_discount_net,
                    'discount' => $line->discount_amount,
                    'vat_rate' => $line->vat_rate,
                    'net' => $line->net_amount,
                    'vat' => $line->vat_amount,
                    'gross' => $line->gross_amount,
                    'xero_code' => $line->xero_code_snapshot,
                ])->all(),
            ], $actor);

            return $sale->load(['creditedSale', 'customer', 'financialDocument', 'lines.part', 'postedBy']);
        }, 3);
    }

    private function creditedSale(
        array $data,
        int $dealerId,
        PartSaleDocumentType $type,
        Contact $customer,
    ): ?PartSale {
        if ($type !== PartSaleDocumentType::CreditNote) {
            return null;
        }

        $source = PartSale::query()
            ->forDealer($dealerId)
            ->where('document_type', PartSaleDocumentType::Invoice->value)
            ->where('status', 'posted')
            ->where('customer_id', $customer->getKey())
            ->lockForUpdate()
            ->find($data['credited_sale_id'] ?? null);

        if ($source === null) {
            throw ValidationException::withMessages([
                'credited_sale_id' => 'Select a posted parts invoice for this customer.',
            ]);
        }

        return $source;
    }

    private function invoiceAmounts(array $lineData, int $quantity): array
    {
        $unitPrice = DecimalMoney::cents((string) $lineData['unit_price_net']);
        $discountRate = DecimalMoney::rateBasisPoints((string) ($lineData['discount_rate'] ?? '0'));
        $vatRate = DecimalMoney::rateBasisPoints((string) $lineData['vat_rate']);
        $base = $this->multiplyMoneyByQuantity($unitPrice, $quantity);
        $discount = DecimalMoney::percentage($base, $discountRate);
        $net = $base - $discount;
        $vat = DecimalMoney::percentage($net, $vatRate);

        return [
            'credited_line_id' => null,
            'unit_price' => $unitPrice,
            'unit_after_discount' => $this->divideMoneyByQuantity($net, $quantity),
            'discount_rate' => $discountRate,
            'discount' => $discount,
            'vat_rate' => $vatRate,
            'net' => $net,
            'vat' => $vat,
            'unit_cost' => 0,
        ];
    }

    private function creditAmounts(
        ?PartSale $creditedSale,
        array $lineData,
        Part $part,
        int $quantity,
        int $index,
    ): array {
        $sourceLine = PartSaleLine::query()
            ->where('part_sale_id', $creditedSale?->getKey())
            ->where('part_id', $part->getKey())
            ->lockForUpdate()
            ->find($lineData['credited_part_sale_line_id'] ?? null);

        if ($sourceLine === null) {
            throw ValidationException::withMessages([
                "lines.{$index}.credited_part_sale_line_id" => 'The selected source line does not belong to this customer invoice.',
            ]);
        }

        if (DecimalMoney::cents((string) $sourceLine->unit_price_after_discount_net) < 0) {
            throw ValidationException::withMessages([
                "lines.{$index}.credited_part_sale_line_id" => 'A negative legacy sale line cannot be used for a customer credit note.',
            ]);
        }

        $alreadyCredited = PartSaleLine::query()
            ->where('credited_part_sale_line_id', $sourceLine->getKey())
            ->whereHas('partSale', fn ($query) => $query
                ->where('document_type', PartSaleDocumentType::CreditNote->value)
                ->where('status', 'posted'))
            ->sum('quantity');
        $remaining = DecimalQuantity::thousandths((string) $sourceLine->quantity)
            - DecimalQuantity::thousandths((string) $alreadyCredited);

        if ($quantity > $remaining) {
            throw ValidationException::withMessages([
                "lines.{$index}.quantity" => 'The credit quantity exceeds the uncredited quantity on the customer invoice.',
            ]);
        }

        $originalPrice = DecimalMoney::cents((string) $sourceLine->unit_price_net);
        $unitPrice = filled($lineData['unit_price_net'] ?? null)
            ? DecimalMoney::cents((string) $lineData['unit_price_net'])
            : $originalPrice;
        if ($unitPrice < 0 || $unitPrice > $originalPrice) {
            throw ValidationException::withMessages([
                "lines.{$index}.unit_price_net" => 'The credit price must be between zero and the original invoice price.',
            ]);
        }
        $discountRate = DecimalMoney::rateBasisPoints((string) $sourceLine->discount_rate);
        $vatRate = DecimalMoney::rateBasisPoints((string) $sourceLine->vat_rate);
        $base = $this->multiplyMoneyByQuantity($unitPrice, $quantity);
        $creditedAmounts = PartSaleLine::query()
            ->where('credited_part_sale_line_id', $sourceLine->getKey())
            ->whereHas('partSale', fn ($query) => $query->where('document_type', 'credit_note')->where('status', 'posted'))
            ->selectRaw('COALESCE(SUM(net_amount), 0) AS net, COALESCE(SUM(vat_amount), 0) AS vat, COALESCE(SUM(CASE WHEN unit_price_net != ? THEN 1 ELSE 0 END), 0) AS changed_prices', [DecimalMoney::decimal($originalPrice)])
            ->first();
        $remainingNet = DecimalMoney::cents((string) $sourceLine->net_amount) - DecimalMoney::cents((string) $creditedAmounts->net);
        $remainingVat = DecimalMoney::cents((string) $sourceLine->vat_amount) - DecimalMoney::cents((string) $creditedAmounts->vat);
        if ($unitPrice === $originalPrice) {
            $originalQuantity = DecimalQuantity::thousandths((string) $sourceLine->quantity);
            if ($quantity === $remaining && (int) $creditedAmounts->changed_prices === 0) {
                $net = $remainingNet;
                $vat = $remainingVat;
            } else {
                $net = min($remainingNet, intdiv(DecimalMoney::cents((string) $sourceLine->net_amount) * $quantity + intdiv($originalQuantity, 2), $originalQuantity));
                $vat = min($remainingVat, intdiv(DecimalMoney::cents((string) $sourceLine->vat_amount) * $quantity + intdiv($originalQuantity, 2), $originalQuantity));
            }
        } else {
            $net = $base - DecimalMoney::percentage($base, $discountRate);
            $vat = DecimalMoney::percentage($net, $vatRate);
        }
        if ($net > $remainingNet || $vat > $remainingVat) {
            throw ValidationException::withMessages(["lines.{$index}.unit_price_net" => 'The credit exceeds the remaining value of the original invoice line.']);
        }
        $unitAfterDiscount = $this->divideMoneyByQuantity($net, $quantity);

        return [
            'credited_line_id' => (int) $sourceLine->getKey(),
            'unit_price' => $unitPrice,
            'unit_after_discount' => $unitAfterDiscount,
            'discount_rate' => $discountRate,
            'discount' => $base - $net,
            'vat_rate' => $vatRate,
            'net' => $net,
            'vat' => $vat,
            'unit_cost' => DecimalMoney::cents((string) ($sourceLine->unit_cost_net_snapshot ?? '0')),
            'description' => $sourceLine->description_snapshot,
            'part_code' => $sourceLine->part_code_snapshot,
            'additional_description' => $sourceLine->additional_description_snapshot,
            'xero_code' => $sourceLine->xero_code_snapshot,
        ];
    }

    private function multiplyMoneyByQuantity(int $unitCents, int $quantityThousandths): int
    {
        return intdiv(($unitCents * $quantityThousandths) + 500, 1000);
    }

    private function divideMoneyByQuantity(int $amountCents, int $quantityThousandths): int
    {
        return intdiv(($amountCents * 1000) + intdiv($quantityThousandths, 2), $quantityThousandths);
    }

    private function customerName(Contact $customer): string
    {
        $company = trim((string) $customer->name);

        if ($company !== '') {
            return $company;
        }

        $person = trim(implode(' ', array_filter([$customer->first_name, $customer->last_name])));

        return $person !== '' ? $person : "Customer #{$customer->getKey()}";
    }

    private function documentLabel(PartSale $sale): string
    {
        if (filled($sale->legacy_document_number)) {
            return (string) $sale->legacy_document_number;
        }

        $type = $sale->document_type instanceof PartSaleDocumentType
            ? $sale->document_type
            : PartSaleDocumentType::from((string) $sale->document_type);

        return $type->documentPrefix().'-'.str_pad((string) $sale->number, 4, '0', STR_PAD_LEFT);
    }
}
