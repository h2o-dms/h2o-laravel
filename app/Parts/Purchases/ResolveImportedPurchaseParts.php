<?php

namespace App\Parts\Purchases;

use App\Models\Part;
use App\Models\User;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ResolveImportedPurchaseParts
{
    // Called inside the purchase transaction after locking the dealer.
    public function handle(array $lines, PartPurchaseType $type, User $actor): array
    {
        $retailPrices = [];
        $newDefinitions = [];
        foreach ($lines as $index => &$line) {
            $new = $line['new_part'] ?? null;
            if ($new !== null) {
                if ($type !== PartPurchaseType::Invoice || ! empty($line['part_id'])) {
                    throw ValidationException::withMessages(["lines.{$index}.new_part" => 'New parts can only be added to a purchase invoice.']);
                }
                Gate::forUser($actor)->authorize('create', Part::class);
                $code = mb_strtoupper(trim($new['code']));
                $definition = [trim($new['name']), DecimalMoney::rateBasisPoints($new['retail_vat']), DecimalMoney::rateBasisPoints($new['service_vat'])];
                if (isset($newDefinitions[$code]) && $newDefinitions[$code] !== $definition) {
                    throw ValidationException::withMessages(["lines.{$index}.new_part" => 'Use the same name and VAT rates for repeated new part codes.']);
                }
                $newDefinitions[$code] = $definition;
                $matches = Part::query()->forDealer((int) $actor->dealer_id)->where('status', 'active')
                    ->whereRaw('UPPER(TRIM(code)) = ?', [$code])->lockForUpdate()->limit(2)->get();
                if ($matches->count() > 1) {
                    throw ValidationException::withMessages(["lines.{$index}.new_part" => 'Resolve the duplicate active part codes before posting.']);
                }
                $part = $matches->first();
                if (! $part) {
                    $part = Part::query()->create(['dealer_id' => $actor->dealer_id, 'code' => $code, 'name' => trim($new['name']), 'status' => 'active', 'stock' => '0.000']);
                    $part->extra()->create(['stock' => 0, 'cost_price' => $line['unit_cost_net'], 'price' => $line['retail_price'],
                        'retail_vat' => $new['retail_vat'], 'service_vat' => $new['service_vat'],
                        'retail_price' => DecimalMoney::decimal(DecimalMoney::cents($line['retail_price']) + DecimalMoney::percentage(DecimalMoney::cents($line['retail_price']), DecimalMoney::rateBasisPoints($new['retail_vat']))),
                        'custom' => [], 'xero_p_code' => null, 'xero_s_code' => null, 'xero_c_code' => null]);
                }
                $line['part_id'] = (int) $part->getKey();
            }
            if (isset($line['retail_price'])) {
                if ($type !== PartPurchaseType::Invoice) {
                    throw ValidationException::withMessages(["lines.{$index}.retail_price" => 'Credit notes cannot change the catalogue retail price.']);
                }
                $part = Part::query()->forDealer((int) $actor->dealer_id)->where('status', 'active')->with('extra')->lockForUpdate()->findOrFail($line['part_id']);
                Gate::forUser($actor)->authorize('update', $part);
                $price = DecimalMoney::cents($line['retail_price']);
                if (isset($retailPrices[$part->getKey()]) && $retailPrices[$part->getKey()] !== $price) {
                    throw ValidationException::withMessages(["lines.{$index}.retail_price" => 'Use the same retail price for repeated part lines.']);
                }
                $retailPrices[$part->getKey()] = $price;
                $rate = $part->extra?->retail_vat ?? '0.00';
                $part->extra()->updateOrCreate(['id' => $part->getKey()], ['price' => DecimalMoney::decimal($price),
                    'retail_price' => DecimalMoney::decimal($price + DecimalMoney::percentage($price, DecimalMoney::rateBasisPoints($rate)))]);
            }
        }
        unset($line);

        return $lines;
    }
}
