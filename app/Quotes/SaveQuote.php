<?php

namespace App\Quotes;

use App\Documents\DealerDocumentNumber;
use App\Models\Apr;
use App\Models\Cost;
use App\Models\Lead;
use App\Models\Part;
use App\Models\Quote;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Parts\DecimalQuantity;
use App\Sales\Financials\DecimalMoney;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveQuote
{
    public function __construct(private DealerDocumentNumber $numbers) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, User $actor, ?Quote $quote = null): Quote
    {
        return DB::transaction(function () use ($data, $actor, $quote): Quote {
            $dealerId = (int) $actor->dealer_id;
            if ($quote !== null) {
                $quote = Quote::query()
                    ->forDealer($dealerId)
                    ->lockForUpdate()
                    ->findOrFail($quote->getKey());
            }
            $existingVatTypeIds = $quote?->quoteLines()
                ->pluck('vat_type_id')
                ->filter()
                ->map(fn (mixed $id): int => (int) $id)
                ->all() ?? [];
            $lead = Lead::query()
                ->forDealer($dealerId)
                ->when(
                    $quote === null || (int) $quote->lead_id !== (int) $data['lead_id'],
                    fn ($query) => $query->where('status', 'open'),
                )
                ->findOrFail($data['lead_id']);
            $apr = filled($data['apr_id'] ?? null)
                ? Apr::query()->findOrFail($data['apr_id'])
                : null;
            $isNew = $quote === null;
            $number = $quote?->number ?? $this->numbers->next($dealerId, 'quote');
            $documentDate = CarbonImmutable::parse(
                $data['document_date'],
                config('h2o.display_timezone'),
            );
            $leadName = trim(implode(' ', array_filter([$lead->first_name, $lead->last_name])));
            $leadName = $leadName !== '' ? $leadName : "Lead #{$lead->getKey()}";
            $displayNumber = $this->documentLabel($number, (int) ($quote?->version ?? 1));

            $attributes = [
                'number' => $number,
                'version' => (int) ($quote?->version ?? 1),
                'status' => $quote?->status ?? 'draft',
                'document_date' => $documentDate->toDateString(),
                'date' => $documentDate->startOfDay()->utc(),
                'added_by' => $quote?->added_by ?: $actor->name,
                'lead_id' => $lead->getKey(),
                'lead_name' => $leadName,
                'lead_address_snapshot' => $lead->address ?? [],
                'lead_email_snapshot' => $lead->email ?: null,
                'lead_phone_snapshot' => $lead->mobile_number ?: $lead->phone_number,
                'dealer_id' => $dealerId,
                'xero_id' => $quote?->xero_id ?: $displayNumber,
                'reference' => ($data['reference'] ?? null) ?: null,
                'update_date' => now('UTC'),
                'note' => ($data['note'] ?? null) ?: '',
                'currency_code' => $actor->dealer?->currency ?: 'EUR',
                'apr_id' => $apr?->getKey(),
                'apr_name_snapshot' => $apr?->name,
                'apr_periods_snapshot' => $apr?->periods,
                'updated_by_user_id' => $actor->getKey(),
            ];

            if ($isNew) {
                $attributes['created_by_user_id'] = $actor->getKey();
                $quote = Quote::query()->create($attributes);
            } else {
                $quote->update($attributes);
                $quote->quoteLines()->delete();
            }

            $netTotal = 0;
            $vatTotal = 0;

            foreach ($data['lines'] as $index => $lineData) {
                $type = QuoteLineType::from($lineData['item_type']);
                $item = $this->item($type, $lineData['item_id'] ?? null, $dealerId, $index);
                $quantity = DecimalQuantity::thousandths((string) $lineData['quantity']);
                $unitPrice = DecimalMoney::cents((string) $lineData['unit_price_net']);
                $discountRate = DecimalMoney::rateBasisPoints((string) ($lineData['discount_rate'] ?? '0'));
                $vatType = $this->lineVatType(
                    $lineData,
                    $type,
                    $item,
                    $dealerId,
                    $index,
                    $existingVatTypeIds,
                );
                $vatRate = DecimalMoney::rateBasisPoints((string) ($vatType?->rate ?? $lineData['vat_rate'] ?? '0'));
                $base = $this->multiplyMoneyByQuantity($unitPrice, $quantity);
                $discount = DecimalMoney::percentage($base, $discountRate);
                $net = $base - $discount;
                $vat = DecimalMoney::percentage($net, $vatRate);
                $code = trim((string) ($lineData['item_code'] ?? ''));
                $description = trim((string) $lineData['description']);
                $additionalDescription = trim((string) ($lineData['additional_description'] ?? ''));

                $quote->quoteLines()->create([
                    'item_id' => $item?->getKey(),
                    'item_type' => $type->value,
                    'description' => $description,
                    'qty' => DecimalQuantity::decimal($quantity),
                    'price' => DecimalMoney::decimal($unitPrice),
                    'vat' => DecimalMoney::decimal($vatRate),
                    'discount' => DecimalMoney::decimal($discountRate),
                    'total' => DecimalMoney::decimal($net),
                    'code' => $code,
                    'order' => $index,
                    'additional_description' => $additionalDescription ?: null,
                    'quantity' => DecimalQuantity::decimal($quantity),
                    'unit_price_net' => DecimalMoney::decimal($unitPrice),
                    'discount_rate' => DecimalMoney::decimal($discountRate),
                    'discount_amount' => DecimalMoney::decimal($discount),
                    'vat_rate' => DecimalMoney::decimal($vatRate),
                    'vat_type_id' => $vatType?->getKey(),
                    'net_amount' => DecimalMoney::decimal($net),
                    'vat_amount' => DecimalMoney::decimal($vat),
                    'gross_amount' => DecimalMoney::decimal($net + $vat),
                    'item_code_snapshot' => $code ?: null,
                    'item_description_snapshot' => $description,
                    'additional_description_snapshot' => $additionalDescription ?: null,
                ]);

                $netTotal += $net;
                $vatTotal += $vat;
            }

            $quote->update([
                'net_total' => DecimalMoney::decimal($netTotal),
                'vat_total' => DecimalMoney::decimal($vatTotal),
                'gross_total' => DecimalMoney::decimal($netTotal + $vatTotal),
            ]);

            return $quote->load(['apr', 'createdBy:id,name', 'documents', 'lead', 'quoteLines']);
        }, 3);
    }

    private function item(QuoteLineType $type, mixed $itemId, int $dealerId, int $index): ?Model
    {
        if (! $type->requiresItem()) {
            return null;
        }

        $model = match ($type) {
            QuoteLineType::Stock => Vehicle::class,
            QuoteLineType::Part => Part::class,
            QuoteLineType::Cost => Cost::class,
            QuoteLineType::FreeType => null,
        };
        $item = $model::query()->forDealer($dealerId)->find($itemId);

        if ($item === null) {
            throw ValidationException::withMessages([
                "lines.{$index}.item_id" => 'Select an item belonging to the current dealer.',
            ]);
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<int, int>  $existingVatTypeIds
     */
    private function lineVatType(
        array $line,
        QuoteLineType $type,
        ?Model $item,
        int $dealerId,
        int $index,
        array $existingVatTypeIds,
    ): ?VatType {
        $vatTypeId = (int) ($line['vat_type_id'] ?? 0);

        if ($vatTypeId === 0 || $type === QuoteLineType::FreeType) {
            return null;
        }

        $vatType = VatType::query()
            ->forDealer($dealerId)
            ->where('type', 'sales')
            ->find($vatTypeId);
        $defaultId = match ($type) {
            QuoteLineType::Part => (int) ($item?->extra?->retail_vat_type_id ?? 0),
            QuoteLineType::Cost => (int) ($item?->sales_vat_type_id ?? 0),
            default => 0,
        };
        $isExisting = in_array($vatTypeId, $existingVatTypeIds, true);
        $hasScope = match ($type) {
            QuoteLineType::Part => (bool) $vatType?->parts && $vatType?->parts_type === 'retail',
            QuoteLineType::Cost => in_array(
                $item?->category_key?->value,
                $vatType?->cost_categories ?? [],
                true,
            ),
            QuoteLineType::Stock => (bool) $vatType?->applies_to_vehicles
                && $vatType?->scheme === $item?->vatType?->scheme,
            QuoteLineType::FreeType => true,
        };

        if ($vatType === null
            || ($vatType->status !== 'active' && ! $isExisting && $defaultId !== $vatTypeId)
            || (! $hasScope && ! $isExisting && $defaultId !== $vatTypeId)) {
            throw ValidationException::withMessages([
                "lines.{$index}.vat_type_id" => 'The selected VAT rate is not available for this quote line.',
            ]);
        }

        return $vatType;
    }

    private function multiplyMoneyByQuantity(int $unitCents, int $quantityThousandths): int
    {
        return intdiv(($unitCents * $quantityThousandths) + 500, 1000);
    }

    private function documentLabel(int $number, int $version): string
    {
        $label = 'QUOTE-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

        return $version > 1 ? "{$label}-V{$version}" : $label;
    }
}
