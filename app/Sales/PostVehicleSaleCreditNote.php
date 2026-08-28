<?php

namespace App\Sales;

use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Dealer;
use App\Models\FinancialDocumentLine;
use App\Models\Sale;
use App\Models\User;
use App\Models\VehicleSaleCreditNote;
use App\Models\VehicleSaleCreditNoteLine;
use App\Sales\Financials\DecimalMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PostVehicleSaleCreditNote
{
    public function __construct(
        private readonly DealerDocumentNumber $numbers,
        private readonly FinancialDocumentRegistrar $documents,
    ) {}

    /** @param array{document_date:string,reason:string,lines:array<int,array{financial_document_line_id:int,gross_amount:string}>} $data */
    public function handle(Sale $sale, array $data, User $actor): VehicleSaleCreditNote
    {
        return DB::transaction(function () use ($sale, $data, $actor): VehicleSaleCreditNote {
            $sale = Sale::query()
                ->where('dealer_id', $actor->dealer_id)
                ->with(['customer', 'financialDocument.lines', 'vehicle'])
                ->lockForUpdate()
                ->findOrFail($sale->getKey());

            if ($sale->status !== VehicleSaleStatus::Sold->value || ! $sale->financialDocument) {
                throw ValidationException::withMessages([
                    'sale' => 'Credit notes require a sold vehicle with an H2O invoice.',
                ]);
            }

            $dealer = Dealer::query()->lockForUpdate()->findOrFail($sale->dealer_id);
            $this->validateDate($dealer, $data['document_date']);
            $number = $this->numbers->next((int) $dealer->getKey(), FinancialDocumentFamily::CreditNote->value);
            $credit = VehicleSaleCreditNote::query()->create([
                'dealer_id' => $dealer->getKey(),
                'sale_id' => $sale->getKey(),
                'number' => $number,
                'document_date' => $data['document_date'],
                'reason' => trim($data['reason']),
                'net_total' => '0.00',
                'vat_total' => '0.00',
                'gross_total' => '0.00',
                'is_full_credit' => false,
                'posted_at' => now('UTC'),
                'posted_by_user_id' => $actor->getKey(),
            ]);
            $netTotal = 0;
            $vatTotal = 0;
            $documentLines = [];

            foreach ($data['lines'] as $index => $lineData) {
                $source = FinancialDocumentLine::query()
                    ->where('financial_document_id', $sale->financial_document_id)
                    ->lockForUpdate()
                    ->find($lineData['financial_document_line_id']);

                if (! $source) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.financial_document_line_id" => 'The selected line is not part of the original vehicle invoice.',
                    ]);
                }

                $sourceGross = DecimalMoney::cents((string) $source->gross_amount);
                $alreadyGross = DecimalMoney::cents((string) VehicleSaleCreditNoteLine::query()
                    ->where('financial_document_line_id', $source->getKey())
                    ->sum('gross_amount'));
                $alreadyNet = DecimalMoney::cents((string) VehicleSaleCreditNoteLine::query()
                    ->where('financial_document_line_id', $source->getKey())
                    ->sum('net_amount'));
                $alreadyVat = DecimalMoney::cents((string) VehicleSaleCreditNoteLine::query()
                    ->where('financial_document_line_id', $source->getKey())
                    ->sum('vat_amount'));
                $gross = DecimalMoney::cents((string) $lineData['gross_amount']);
                $remainingGross = $sourceGross - $alreadyGross;

                if ($gross > $remainingGross) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.gross_amount" => 'The credit amount exceeds the remaining invoiced value.',
                    ]);
                }

                if ($gross === $remainingGross) {
                    $net = DecimalMoney::cents((string) $source->net_amount) - $alreadyNet;
                    $vat = DecimalMoney::cents((string) $source->vat_amount) - $alreadyVat;
                } else {
                    $net = $this->proRata(DecimalMoney::cents((string) $source->net_amount), $gross, $sourceGross);
                    $vat = $gross - $net;
                }

                $creditLine = $credit->lines()->create([
                    'financial_document_line_id' => $source->getKey(),
                    'net_amount' => DecimalMoney::decimal($net),
                    'vat_amount' => DecimalMoney::decimal($vat),
                    'gross_amount' => DecimalMoney::decimal($gross),
                ]);
                $netTotal += $net;
                $vatTotal += $vat;
                $documentLines[] = [
                    'source_type' => 'vehicle_sale_credit_note_line',
                    'source_id' => (int) $creditLine->getKey(),
                    'credited_source_type' => $source->source_line_type,
                    'credited_source_id' => (int) $source->source_line_id,
                    'item_id' => $source->catalogue_item_id,
                    'item_type' => $source->catalogue_item_type,
                    'code' => $source->code_snapshot,
                    'description' => $source->description_snapshot,
                    'quantity' => '1.000',
                    'unit_net' => DecimalMoney::decimal($net),
                    'discount' => '0.00',
                    'vat_rate' => (string) $source->vat_rate,
                    'net' => DecimalMoney::decimal($net),
                    'vat' => DecimalMoney::decimal($vat),
                    'gross' => DecimalMoney::decimal($gross),
                    'xero_code' => $source->xero_code_snapshot,
                ];
            }

            $grossTotal = $netTotal + $vatTotal;
            $creditedGross = DecimalMoney::cents((string) VehicleSaleCreditNote::query()
                ->where('sale_id', $sale->getKey())
                ->sum('gross_total')) + $grossTotal;
            $credit->update([
                'net_total' => DecimalMoney::decimal($netTotal),
                'vat_total' => DecimalMoney::decimal($vatTotal),
                'gross_total' => DecimalMoney::decimal($grossTotal),
                'is_full_credit' => $creditedGross === DecimalMoney::cents((string) $sale->financialDocument->gross_total),
            ]);
            $original = $sale->financialDocument;
            $this->documents->register($credit, 'vehicle_sale_credit_note', [
                'family' => FinancialDocumentFamily::CreditNote,
                'direction' => FinancialDocumentDirection::Receivable,
                'type' => FinancialDocumentType::CreditNote,
                'number' => $number,
                'date' => $data['document_date'],
                'contact' => $sale->customer,
                'name' => $original->counterparty_name_snapshot,
                'address' => $original->counterparty_address_snapshot ?? [],
                'email' => $original->counterparty_email_snapshot,
                'phone' => $original->counterparty_phone_snapshot,
                'reference' => trim($data['reason']),
                'currency' => $original->currency,
                'net' => DecimalMoney::decimal($netTotal),
                'vat' => DecimalMoney::decimal($vatTotal),
                'gross' => DecimalMoney::decimal($grossTotal),
                'credited_document_id' => $original->getKey(),
                'lines' => $documentLines,
            ], $actor);

            return $credit->fresh(['financialDocument', 'lines']);
        }, 3);
    }

    private function proRata(int $amount, int $creditGross, int $sourceGross): int
    {
        return intdiv(($amount * $creditGross) + intdiv($sourceGross, 2), $sourceGross);
    }

    private function validateDate(Dealer $dealer, string $dateValue): void
    {
        $date = CarbonImmutable::createFromFormat('Y-m-d', $dateValue, 'UTC')->startOfDay();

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
}
