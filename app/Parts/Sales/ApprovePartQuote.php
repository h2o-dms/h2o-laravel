<?php

namespace App\Parts\Sales;

use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\User;
use App\Parts\DecimalQuantity;
use App\Parts\PartInventoryLedger;
use App\Parts\PartMovementType;
use App\Sales\Financials\MoneyBreakdown;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApprovePartQuote
{
    public function handle(int $id, User $actor): PartSale
    {
        return DB::transaction(function () use ($id, $actor): PartSale {
            $dealer = Dealer::query()->lockForUpdate()->findOrFail($actor->dealer_id);
            $sale = PartSale::query()->forDealer($dealer->id)->with(['lines', 'customer'])->lockForUpdate()->findOrFail($id);
            if ($sale->document_type === PartSaleDocumentType::Invoice && $sale->status === 'posted') {
                return $sale;
            }
            if ($sale->document_type !== PartSaleDocumentType::Quote || $sale->financial_document_id || $sale->lines->isEmpty() || $sale->status === 'deleted') {
                throw ValidationException::withMessages(['quote' => 'Select an unissued parts quote with at least one line.']);
            }
            if ($sale->customer && (int) $sale->customer->dealer_id !== (int) $dealer->id) {
                throw ValidationException::withMessages(['quote' => 'The quote customer must belong to this dealer.']);
            }
            $documentDate = $sale->document_date?->toDateString() ?? now(config('h2o.display_timezone'))->toDateString();
            if (! $dealer->activePeriodContains($documentDate)) {
                throw ValidationException::withMessages(['quote' => 'The invoice cannot be issued because its document date is outside the active accounting period.']);
            }

            foreach ($sale->lines as $line) {
                if (! $line->part_id) {
                    continue;
                }
                $part = Part::query()->forDealer($dealer->id)->where('status', 'active')->with('extra')->lockForUpdate()->find($line->part_id);
                if (! $part || DecimalQuantity::thousandths($line->quantity) <= 0) {
                    throw ValidationException::withMessages(['quote' => 'Review the part and quantity for '.$line->description_snapshot.' before approving.']);
                }
                $cost = $line->unit_cost_net_snapshot ?? $part->extra?->cost_price ?? '0.00';
                try {
                    app(PartInventoryLedger::class)->post(
                        part: $part, type: PartMovementType::RetailSale,
                        quantity: DecimalQuantity::decimal(-DecimalQuantity::thousandths($line->quantity)),
                        idempotencyKey: 'part-sale-line:'.$line->id, occurredAt: CarbonImmutable::now('UTC'),
                        unitCost: new MoneyBreakdown((string) $cost, '0.00', (string) $cost), unitCostVatRate: '0.00',
                        sourceType: 'part_counter_sale', sourceId: $sale->id, sourceLineId: $line->id, postedBy: $actor,
                        notes: 'Approved parts quote '.PartSaleData::documentLabel($sale),
                        minimumBalance: DecimalQuantity::decimal(-max(0, (int) $dealer->part_sale_tolerance) * 1000),
                    );
                } catch (DomainException $exception) {
                    throw ValidationException::withMessages(['quote' => $part->code.': '.$exception->getMessage()]);
                }
                $line->update(['unit_cost_net_snapshot' => $cost]);
            }
            $sale->update(['document_type' => PartSaleDocumentType::Invoice, 'status' => 'posted',
                ...(array_key_exists('is_quote', $sale->getAttributes()) ? ['is_quote' => 0] : []),
                'number' => $sale->number ?? app(DealerDocumentNumber::class)->next($dealer->id, PartSaleDocumentType::Invoice->sequenceFamily()),
                'document_date' => $documentDate, 'posted_at' => now('UTC'), 'posted_by_user_id' => $actor->id]);
            app(FinancialDocumentRegistrar::class)->register($sale, 'part_sale', [
                'family' => FinancialDocumentFamily::Invoice, 'direction' => FinancialDocumentDirection::Receivable, 'type' => FinancialDocumentType::Invoice,
                'number' => $sale->number, 'date' => $sale->document_date->toDateString(), 'contact' => $sale->customer,
                'name' => $sale->customer_name_snapshot ?: 'Counter sale', 'address' => $sale->customer_address_snapshot ?? [],
                'email' => $sale->customer_email_snapshot, 'phone' => $sale->customer_phone_snapshot, 'reference' => $sale->reference,
                'currency' => $dealer->currency ?: 'EUR', 'net' => $sale->net_total, 'vat' => $sale->vat_total, 'gross' => $sale->gross_total,
                'lines' => $sale->lines->map(fn ($line) => [
                    'source_type' => 'part_sale_line', 'source_id' => $line->id, 'item_id' => $line->part_id ?: null,
                    'item_type' => $line->part_id ? 'part' : 'freetype', 'code' => $line->part_code_snapshot,
                    'description' => $line->additional_description_snapshot ?: $line->description_snapshot,
                    'quantity' => $line->quantity, 'unit_net' => $line->unit_price_net, 'discount' => $line->discount_amount,
                    'vat_rate' => $line->vat_rate, 'net' => $line->net_amount, 'vat' => $line->vat_amount, 'gross' => $line->gross_amount, 'xero_code' => $line->xero_code_snapshot,
                ])->all(),
            ], $actor);

            return $sale;
        }, 3);
    }
}
