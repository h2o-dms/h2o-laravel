<?php

namespace App\JobCards;

use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Dealer;
use App\Models\FinancialDocumentLine;
use App\Models\JobCard;
use App\Models\JobCardCreditNote;
use App\Models\JobCardCreditNoteLine;
use App\Models\JobCardLine;
use App\Models\Part;
use App\Models\User;
use App\Parts\DecimalQuantity;
use App\Parts\PartInventoryLedger;
use App\Parts\PartMovementType;
use App\Sales\Financials\DecimalMoney;
use App\Sales\Financials\MoneyBreakdown;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PostJobCardCreditNote
{
    public function __construct(
        private readonly PartInventoryLedger $inventory,
        private readonly DealerDocumentNumber $numbers,
        private readonly FinancialDocumentRegistrar $documents,
        private readonly JobCardActivityLogger $activity,
    ) {}

    /** @param array{document_date:string,reason:string,lines:array<int,array{job_card_line_id:int,quantity:string,return_to_stock:bool}>} $data */
    public function handle(JobCard $jobCard, array $data, User $actor): JobCardCreditNote
    {
        return DB::transaction(function () use ($jobCard, $data, $actor): JobCardCreditNote {
            $jobCard = JobCard::query()
                ->where('dealer_id', $actor->dealer_id)
                ->with(['contact', 'financialDocument.lines'])
                ->lockForUpdate()
                ->findOrFail($jobCard->getKey());

            if (strtolower(trim((string) $jobCard->status)) !== 'closed' || ! $jobCard->financialDocument) {
                throw ValidationException::withMessages([
                    'job_card' => 'Credit notes require a closed, invoiced job card.',
                ]);
            }

            $dealer = Dealer::query()->lockForUpdate()->findOrFail($jobCard->dealer_id);
            $this->validateDate($dealer, $data['document_date']);
            $number = $this->numbers->next((int) $dealer->getKey(), FinancialDocumentFamily::CreditNote->value);
            $credit = JobCardCreditNote::query()->create([
                'dealer_id' => $dealer->getKey(),
                'job_card_id' => $jobCard->getKey(),
                'number' => $number,
                'document_date' => $data['document_date'],
                'reason' => trim($data['reason']),
                'net_total' => '0.00',
                'vat_total' => '0.00',
                'gross_total' => '0.00',
                'posted_at' => now('UTC'),
                'posted_by_user_id' => $actor->getKey(),
            ]);

            $netTotal = 0;
            $vatTotal = 0;
            $documentLines = [];

            foreach ($data['lines'] as $index => $lineData) {
                $line = JobCardLine::query()
                    ->where('job_card_id', $jobCard->getKey())
                    ->lockForUpdate()
                    ->findOrFail($lineData['job_card_line_id']);
                $source = $jobCard->financialDocument->lines
                    ->first(fn (FinancialDocumentLine $item): bool => $item->source_line_type === 'job_card_line'
                        && (int) $item->source_line_id === (int) $line->getKey());

                if (! $source) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.job_card_line_id" => 'The selected line is not part of the original invoice.',
                    ]);
                }

                $quantity = DecimalQuantity::thousandths((string) $lineData['quantity']);
                $sourceQuantity = DecimalQuantity::thousandths((string) $source->quantity);
                $alreadyCredited = DecimalQuantity::thousandths((string) JobCardCreditNoteLine::query()
                    ->where('job_card_line_id', $line->getKey())
                    ->sum('quantity'));

                if ($quantity > $sourceQuantity - $alreadyCredited) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.quantity" => 'The credit quantity exceeds the remaining invoiced quantity.',
                    ]);
                }

                $net = $this->proRata(DecimalMoney::cents((string) $source->net_amount), $quantity, $sourceQuantity);
                $vat = $this->proRata(DecimalMoney::cents((string) $source->vat_amount), $quantity, $sourceQuantity);
                $discount = $this->proRata(DecimalMoney::cents((string) $source->discount_amount), $quantity, $sourceQuantity);
                $movementId = null;
                $returnToStock = (bool) $lineData['return_to_stock'] && $line->item_type === 'part';

                $creditLine = $credit->lines()->create([
                    'job_card_line_id' => $line->getKey(),
                    'quantity' => DecimalQuantity::decimal($quantity),
                    'net_amount' => DecimalMoney::decimal($net),
                    'vat_amount' => DecimalMoney::decimal($vat),
                    'gross_amount' => DecimalMoney::decimal($net + $vat),
                    'return_to_stock' => $returnToStock,
                ]);

                if ($returnToStock) {
                    $part = Part::query()->forDealer((int) $dealer->getKey())->lockForUpdate()->findOrFail($line->item_id);
                    $unitCost = DecimalMoney::cents((string) ($line->unit_cost_net_snapshot ?? '0'));
                    $movement = $this->inventory->post(
                        part: $part,
                        type: PartMovementType::CustomerReturn,
                        quantity: DecimalQuantity::decimal($quantity),
                        idempotencyKey: "job-card-credit-line:{$creditLine->getKey()}:return",
                        occurredAt: CarbonImmutable::parse($data['document_date'], 'UTC')->startOfDay(),
                        unitCost: new MoneyBreakdown(
                            DecimalMoney::decimal($unitCost), '0.00', DecimalMoney::decimal($unitCost),
                        ),
                        unitCostVatRate: '0.00',
                        sourceType: 'job_card_credit_note',
                        sourceId: (int) $credit->getKey(),
                        sourceLineId: (int) $creditLine->getKey(),
                        postedBy: $actor,
                        notes: "Credit note CN-{$number} for job card #{$jobCard->number}",
                    );
                    $movementId = $movement->getKey();
                    $creditLine->update(['inventory_movement_id' => $movementId]);
                }

                $netTotal += $net;
                $vatTotal += $vat;
                $documentLines[] = [
                    'source_type' => 'job_card_credit_note_line',
                    'source_id' => (int) $creditLine->getKey(),
                    'credited_source_type' => 'job_card_line',
                    'credited_source_id' => (int) $line->getKey(),
                    'item_id' => $source->catalogue_item_id,
                    'item_type' => $source->catalogue_item_type,
                    'code' => $source->code_snapshot,
                    'description' => $source->description_snapshot,
                    'quantity' => DecimalQuantity::decimal($quantity),
                    'unit_net' => (string) $source->unit_amount_net,
                    'discount' => DecimalMoney::decimal($discount),
                    'vat_rate' => (string) $source->vat_rate,
                    'net' => DecimalMoney::decimal($net),
                    'vat' => DecimalMoney::decimal($vat),
                    'gross' => DecimalMoney::decimal($net + $vat),
                    'xero_code' => $source->xero_code_snapshot,
                ];
            }

            $credit->update([
                'net_total' => DecimalMoney::decimal($netTotal),
                'vat_total' => DecimalMoney::decimal($vatTotal),
                'gross_total' => DecimalMoney::decimal($netTotal + $vatTotal),
            ]);
            $original = $jobCard->financialDocument;
            $this->documents->register($credit, 'job_card_credit_note', [
                'family' => FinancialDocumentFamily::CreditNote,
                'direction' => FinancialDocumentDirection::Receivable,
                'type' => FinancialDocumentType::CreditNote,
                'number' => $number,
                'date' => $data['document_date'],
                'contact' => $jobCard->contact,
                'name' => $original->counterparty_name_snapshot,
                'address' => $original->counterparty_address_snapshot ?? [],
                'email' => $original->counterparty_email_snapshot,
                'phone' => $original->counterparty_phone_snapshot,
                'reference' => trim($data['reason']),
                'currency' => $original->currency,
                'net' => DecimalMoney::decimal($netTotal),
                'vat' => DecimalMoney::decimal($vatTotal),
                'gross' => DecimalMoney::decimal($netTotal + $vatTotal),
                'credited_document_id' => $original->getKey(),
                'lines' => $documentLines,
            ], $actor);

            $this->activity->record(
                $jobCard,
                $actor,
                'credit_note_created',
                'financial',
                "Credit note CN-{$number} created",
                [
                    ['field' => 'Reason', 'before' => null, 'after' => trim($data['reason'])],
                    ['field' => 'Gross total', 'before' => null, 'after' => DecimalMoney::decimal($netTotal + $vatTotal)],
                ],
                ['credit_note_id' => $credit->getKey(), 'financial_document_id' => $credit->financial_document_id],
            );

            return $credit->fresh(['financialDocument', 'lines']);
        }, 3);
    }

    private function proRata(int $amount, int $quantity, int $sourceQuantity): int
    {
        return intdiv(($amount * $quantity) + intdiv($sourceQuantity, 2), $sourceQuantity);
    }

    private function validateDate(Dealer $dealer, string $dateValue): void
    {
        $date = CarbonImmutable::createFromFormat('Y-m-d', $dateValue, 'UTC')->startOfDay();

        if ($dealer->active_period_start && $date->lt($dealer->active_period_start->startOfDay())) {
            throw ValidationException::withMessages(['document_date' => 'The document date is before the dealer active accounting period.']);
        }
        if ($dealer->active_period_end && $date->gt($dealer->active_period_end->endOfDay())) {
            throw ValidationException::withMessages(['document_date' => 'The document date is after the dealer active accounting period.']);
        }
    }
}
