<?php

namespace App\JobCards;

use App\Costs\SaveAppliedVehicleCost;
use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Integrations\DealerIntegrationSettings;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardLine;
use App\Models\JobCardWorkCategory;
use App\Models\Part;
use App\Models\User;
use App\Parts\DecimalQuantity;
use App\Parts\PartInventoryLedger;
use App\Parts\PartMovementType;
use App\Sales\Financials\DecimalMoney;
use App\Sales\Financials\MoneyBreakdown;
use App\Sales\Financials\RecalculateVehicleSaleFinancials;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CloseJobCard
{
    private const CUSTOMER_INVOICE_CATEGORIES = ['Retail Work', 'Other'];

    private const WARRANTY_INVOICE_CATEGORIES = ['Manufacturer Warranty', '3rd Party Warranty'];

    public function __construct(
        private readonly PartInventoryLedger $inventory,
        private readonly DealerDocumentNumber $numbers,
        private readonly FinancialDocumentRegistrar $documents,
        private readonly SaveAppliedVehicleCost $appliedCosts,
        private readonly RecalculateVehicleSaleFinancials $recalculateSaleFinancials,
        private readonly JobCardActivityLogger $activity,
    ) {}

    public function handle(JobCard $jobCard, User $actor, string $documentDate, ?int $closedCategoryId = null, ?int $workCategoryId = null): JobCard
    {
        return DB::transaction(function () use ($jobCard, $actor, $documentDate, $closedCategoryId, $workCategoryId): JobCard {
            $jobCard = JobCard::query()
                ->where('dealer_id', $actor->dealer_id)
                ->with(['contact', 'dealer', 'jobCardLines', 'vehicle', 'workCategory', 'warrantyPartner'])
                ->lockForUpdate()
                ->findOrFail($jobCard->getKey());

            if ($jobCard->archived || strtolower(trim((string) $jobCard->status)) !== 'awaiting approval') {
                throw ValidationException::withMessages([
                    'job_card' => 'Only job cards awaiting approval can be closed.',
                ]);
            }

            if ($jobCard->financial_document_id || $jobCard->closed_at) {
                throw ValidationException::withMessages([
                    'job_card' => 'This job card has already been closed.',
                ]);
            }

            $dealer = Dealer::query()->lockForUpdate()->findOrFail($jobCard->dealer_id);
            $this->validateDocumentDate($dealer, $documentDate);
            $closedCategories = JobCardWorkCategory::query()->where('dealer_id', $dealer->id)->where('status', 'active')->where('job_status', 'closed')->get();
            if ($dealer->closed_pipeline_enabled && $closedCategories->contains(fn ($category) => in_array((string) $category->mandatory, ['yes', '1', 'on'], true)) && ! $closedCategoryId) {
                throw ValidationException::withMessages(['closed_work_category_id' => 'Select a closed pipeline category before closing this job card.']);
            }
            if ($closedCategoryId && (! $dealer->closed_pipeline_enabled || ! $closedCategories->contains('id', $closedCategoryId))) {
                throw ValidationException::withMessages(['closed_work_category_id' => 'Select an active closed category in this dealer.']);
            }
            if ($workCategoryId !== null) {
                $workCategories = $dealer->closed_pipeline_enabled
                    ? JobCardWorkCategory::query()->closedPipelines()
                    : JobCardWorkCategory::query()->availableToDealer((int) $dealer->id)->where('status', 'active');
                $workCategory = $workCategories->find($workCategoryId);
                if (! $workCategory) {
                    throw ValidationException::withMessages(['job_card_work_category_id' => 'Select an active closed pipeline available to this dealer.']);
                }
                $jobCard->job_card_work_category_id = $workCategoryId;
                $jobCard->setRelation('workCategory', $workCategory);
            }
            $category = $jobCard->workCategory?->billingCategory() ?? '';

            if ($category === '') {
                throw ValidationException::withMessages([
                    'job_card_work_category_id' => 'Select a closed pipeline before closing this job card.',
                ]);
            }

            [$contact, $partner] = $this->billingTarget($jobCard, $category);
            $minimumBalance = DecimalQuantity::decimal(
                -max(0, (int) $dealer->part_sale_tolerance) * 1000,
            );
            $netTotal = 0;
            $vatTotal = 0;
            $partsCostTotal = 0;
            $documentLines = [];

            foreach ($jobCard->jobCardLines as $line) {
                $amounts = $this->amounts($line);
                $unitCost = null;
                $movementId = null;
                $appliedCostId = null;

                if ($line->item_type === 'part') {
                    $part = Part::query()
                        ->forDealer((int) $dealer->getKey())
                        ->with('extra')
                        ->lockForUpdate()
                        ->findOrFail($line->item_id);
                    $unitCost = DecimalMoney::cents((string) ($part->extra?->cost_price ?? '0'));
                    $quantity = DecimalQuantity::thousandths((string) $line->qty);
                    $partsCostTotal += $this->multiplyQuantity($unitCost, $quantity);

                    try {
                        $movement = $this->inventory->post(
                            part: $part,
                            type: PartMovementType::JobCardConsumption,
                            quantity: DecimalQuantity::decimal(-$quantity),
                            idempotencyKey: "job-card-line:{$line->getKey()}:consumption",
                            occurredAt: CarbonImmutable::parse($documentDate, 'UTC')->startOfDay(),
                            unitCost: new MoneyBreakdown(
                                DecimalMoney::decimal($unitCost),
                                '0.00',
                                DecimalMoney::decimal($unitCost),
                            ),
                            unitCostVatRate: '0.00',
                            sourceType: 'job_card',
                            sourceId: (int) $jobCard->getKey(),
                            sourceLineId: (int) $line->getKey(),
                            postedBy: $actor,
                            notes: "Job card #{$jobCard->number}",
                            minimumBalance: $minimumBalance,
                        );
                        $movementId = $movement->getKey();
                    } catch (DomainException $exception) {
                        throw ValidationException::withMessages([
                            "lines.{$line->getKey()}.quantity" => $exception->getMessage().' Add stock through Buy Parts.',
                        ]);
                    }
                } elseif (in_array($category, ['Internal Work', 'Internal Warranty'], true)
                    && $jobCard->vehicle_id) {
                    $cost = Cost::query()
                        ->forDealer((int) $dealer->getKey())
                        ->lockForUpdate()
                        ->findOrFail($line->item_id);
                    $appliedCost = $this->appliedCosts->handle(
                        $jobCard->vehicle,
                        $cost,
                        $actor,
                        DecimalMoney::decimal($amounts['net']),
                        $documentDate,
                        $line->additional_description ?: $line->description,
                        internalWarranty: $category === 'Internal Warranty',
                    );
                    $appliedCost->update(['source_type' => 'jobcard', 'source_id' => $jobCard->id]);
                    $appliedCostId = $appliedCost->getKey();
                }

                $line->update([
                    'processed' => true,
                    'unit_cost_net_snapshot' => $unitCost === null ? null : DecimalMoney::decimal($unitCost),
                    'net_amount_snapshot' => DecimalMoney::decimal($amounts['net']),
                    'vat_amount_snapshot' => DecimalMoney::decimal($amounts['vat']),
                    'gross_amount_snapshot' => DecimalMoney::decimal($amounts['net'] + $amounts['vat']),
                    'inventory_movement_id' => $movementId,
                    'applied_cost_id' => $appliedCostId,
                ]);

                $netTotal += $amounts['net'];
                $vatTotal += $amounts['vat'];
                $documentLines[] = [
                    'source_type' => 'job_card_line',
                    'source_id' => (int) $line->getKey(),
                    'item_id' => $line->item_id ?: null,
                    'item_type' => $line->item_type,
                    'code' => $line->code ?: null,
                    'description' => $line->additional_description ?: $line->description,
                    'quantity' => DecimalQuantity::decimal(DecimalQuantity::thousandths((string) $line->qty)),
                    'unit_net' => DecimalMoney::decimal(DecimalMoney::cents((string) $line->price)),
                    'discount' => DecimalMoney::decimal($amounts['discount']),
                    'vat_rate' => DecimalMoney::decimal(DecimalMoney::rateBasisPoints((string) $line->vat)),
                    'net' => DecimalMoney::decimal($amounts['net']),
                    'vat' => DecimalMoney::decimal($amounts['vat']),
                    'gross' => DecimalMoney::decimal($amounts['net'] + $amounts['vat']),
                    'xero_code' => $this->xeroCode($line, (int) $dealer->id),
                ];
            }

            $jobCard->update([
                'job_card_work_category_id' => $jobCard->job_card_work_category_id,
                'closed_work_category_id' => $closedCategoryId,
                'closure_document_date' => $documentDate,
                'closure_net_total' => DecimalMoney::decimal($netTotal),
                'closure_vat_total' => DecimalMoney::decimal($vatTotal),
                'closure_gross_total' => DecimalMoney::decimal($netTotal + $vatTotal),
                'closure_parts_cost_net' => DecimalMoney::decimal($partsCostTotal),
            ]);

            if (($contact || $partner) && $documentLines !== []) {
                $number = $this->numbers->next((int) $dealer->getKey(), FinancialDocumentFamily::Invoice->value);
                $name = $partner?->name ?: $this->contactName($contact);
                $address = $partner?->address ?: ($contact?->address ?? []);

                $this->documents->register($jobCard, 'job_card', [
                    'family' => FinancialDocumentFamily::Invoice,
                    'direction' => FinancialDocumentDirection::Receivable,
                    'type' => FinancialDocumentType::Invoice,
                    'number' => $number,
                    'date' => $documentDate,
                    'contact' => $contact,
                    'name' => $name,
                    'address' => is_array($address) ? $address : [],
                    'email' => $contact?->email,
                    'phone' => $contact?->mobile ?: $contact?->phone_number,
                    'reference' => $jobCard->extra?->claim_number ?: $jobCard->extra?->reference,
                    'currency' => $dealer->currency ?: 'EUR',
                    'net' => DecimalMoney::decimal($netTotal),
                    'vat' => DecimalMoney::decimal($vatTotal),
                    'gross' => DecimalMoney::decimal($netTotal + $vatTotal),
                    'lines' => $documentLines,
                ], $actor);
            }

            $now = now('UTC');
            $jobCard->update([
                'status' => 'closed',
                'closed_at' => $now,
                'closed_by_user_id' => $actor->getKey(),
            ]);
            $jobCard->extra()->updateOrCreate(['id' => $jobCard->getKey()], [
                'approved_by_id' => $actor->getKey(),
            ]);
            $this->activity->record(
                $jobCard,
                $actor,
                $jobCard->financial_document_id ? 'closed_and_invoiced' : 'closed',
                'workflow',
                $jobCard->financial_document_id
                    ? 'Job card approved, closed and invoiced'
                    : 'Job card approved and closed',
                [
                    ['field' => 'Status', 'before' => 'Awaiting approval', 'after' => 'Closed'],
                    ['field' => 'Document date', 'before' => null, 'after' => $documentDate],
                    ['field' => 'Net total', 'before' => null, 'after' => DecimalMoney::decimal($netTotal)],
                    ['field' => 'VAT total', 'before' => null, 'after' => DecimalMoney::decimal($vatTotal)],
                    ['field' => 'Gross total', 'before' => null, 'after' => DecimalMoney::decimal($netTotal + $vatTotal)],
                    ['field' => 'Parts acquisition cost', 'before' => null, 'after' => DecimalMoney::decimal($partsCostTotal)],
                ],
                ['financial_document_id' => $jobCard->financial_document_id],
            );

            if ($jobCard->vehicle) {
                $this->recalculateSaleFinancials->handle($jobCard->vehicle);
            }

            return $jobCard->fresh(['financialDocument']);
        }, 3);
    }

    private function billingTarget(JobCard $jobCard, string $category): array
    {
        if (in_array($category, self::WARRANTY_INVOICE_CATEGORIES, true)) {
            if (! $jobCard->warrantyPartner) {
                throw ValidationException::withMessages([
                    'warranty_partner_id' => 'Select the warranty provider before approving this job card.',
                ]);
            }

            return [null, $jobCard->warrantyPartner];
        }

        if (in_array($category, self::CUSTOMER_INVOICE_CATEGORIES, true)) {
            if ($category === 'Retail Work' && ! $jobCard->contact) {
                throw ValidationException::withMessages([
                    'contact_id' => 'Retail work requires a customer before it can be invoiced.',
                ]);
            }

            return [$jobCard->contact, null];
        }

        return [null, null];
    }

    private function amounts(JobCardLine $line): array
    {
        $quantity = DecimalQuantity::thousandths((string) $line->qty);
        $unit = DecimalMoney::cents((string) $line->price);
        $beforeDiscount = $this->multiplyQuantity($unit, $quantity);
        $discount = DecimalMoney::percentage(
            $beforeDiscount,
            DecimalMoney::rateBasisPoints((string) $line->discount),
        );
        $net = $beforeDiscount - $discount;
        $vat = DecimalMoney::percentage(
            $net,
            DecimalMoney::rateBasisPoints((string) $line->vat),
        );

        return ['net' => $net, 'vat' => $vat, 'discount' => $discount];
    }

    private function multiplyQuantity(int $unitCents, int $quantityThousandths): int
    {
        return intdiv(($unitCents * $quantityThousandths) + 500, 1000);
    }

    private function validateDocumentDate(Dealer $dealer, string $documentDate): void
    {
        $date = CarbonImmutable::createFromFormat('Y-m-d', $documentDate, 'UTC')->startOfDay();

        if ($dealer->active_period_start && $date->lt($dealer->active_period_start->startOfDay())) {
            throw ValidationException::withMessages([
                'document_date' => 'The document date is before the dealer active accounting period.',
            ]);
        }

        if ($dealer->active_period_end && $date->gt($dealer->active_period_end->endOfDay())) {
            throw ValidationException::withMessages([
                'document_date' => 'The document date is after the dealer active accounting period.',
            ]);
        }
    }

    private function contactName(?Contact $contact): string
    {
        if (! $contact) {
            return 'Customer';
        }

        return trim((string) $contact->name)
            ?: trim(implode(' ', array_filter([$contact->first_name, $contact->last_name])));
    }

    private function xeroCode(JobCardLine $line, int $dealerId): ?string
    {
        if ($line->item_type === 'part') {
            return Part::query()->forDealer($dealerId)->with('extra')->find($line->item_id)?->extra?->xero_s_code
                ?: app(DealerIntegrationSettings::class)->xeroAccountCode($dealerId, 'job_card_parts_sales');
        }

        return Cost::query()->forDealer($dealerId)->find($line->item_id)?->xero_code;
    }
}
