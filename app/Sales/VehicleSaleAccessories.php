<?php

namespace App\Sales;

use App\Models\Vehicle;
use App\Parts\DecimalQuantity;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VehicleSaleAccessories
{
    public function options(Vehicle $vehicle): array
    {
        return DB::table('job_cards_lines as l')->join('job_cards as j', 'j.id', '=', 'l.job_card_id')
            ->join('parts as p', fn ($join) => $join->on('p.id', '=', 'l.item_id')->where('p.dealer_id', $vehicle->dealer_id))
            ->leftJoin('parts_extras as pe', 'pe.id', '=', 'p.id')
            ->where('j.dealer_id', $vehicle->dealer_id)->where('j.vehicle_id', $vehicle->id)->where('j.status', 'closed')->where('j.archived', false)
            ->where(fn ($query) => $query->whereNull('j.warranty_partner_id')->orWhere('j.warranty_partner_id', 0))
            ->where('l.item_type', 'part')->orderBy('l.id')
            ->get(['l.*', 'j.number as job_number', 'pe.price', 'pe.retail_vat'])
            ->map(fn ($row) => [
                'lineId' => (int) $row->id, 'partId' => (int) $row->item_id, 'name' => ($row->description ?? '') ?: 'Accessory',
                'qty' => (string) $row->qty, 'amount' => number_format((float) $row->price, 2, '.', ''),
                'vatRate' => number_format((float) ($row->retail_vat ?? 23), 2, '.', ''), 'job' => $row->job_number,
            ])->all();
    }

    public function resolve(Vehicle $vehicle, array $input): array
    {
        if ($input === []) {
            return [];
        }
        $options = collect($this->options($vehicle))->keyBy('lineId');
        $resolved = [];
        $seen = [];
        foreach ($input as $index => $row) {
            $option = $options->get((int) $row['lineId']);
            if (! $option || isset($seen[$option['lineId']])) {
                throw ValidationException::withMessages(["accessories.{$index}.lineId" => 'Choose a different part from a closed job card on this vehicle.']);
            }
            $seen[$option['lineId']] = true;
            $resolved[] = [
                'lineId' => $option['lineId'], 'partId' => $option['partId'], 'name' => $option['name'],
                'qty' => DecimalQuantity::decimal(DecimalQuantity::thousandths((string) $row['qty'])),
                'amount' => number_format((float) $row['amount'], 2, '.', ''),
                'vatRate' => number_format((float) $row['vatRate'], 2, '.', ''),
            ];
        }

        return $resolved;
    }

    public static function charges(array $accessories): array
    {
        return array_map(function (array $row): array {
            $unit = DecimalMoney::cents(number_format((float) ($row['amount'] ?? 0), 2, '.', ''));
            $qty = DecimalQuantity::thousandths((string) ($row['qty'] ?? 1));
            $net = intdiv($unit * $qty + 500, 1000);
            $rate = number_format((float) ($row['vatRate'] ?? 0), 2, '.', '');
            $vat = DecimalMoney::percentage($net, DecimalMoney::rateBasisPoints($rate));

            return [
                'description' => $row['name'] ?? 'Accessory', 'quantity' => DecimalQuantity::decimal($qty),
                'unit_net' => DecimalMoney::decimal($unit), 'net_amount' => DecimalMoney::decimal($net),
                'vat_rate' => $rate, 'vat_amount' => DecimalMoney::decimal($vat), 'gross_amount' => DecimalMoney::decimal($net + $vat),
                'line_id' => (int) ($row['lineId'] ?? 0), 'part_id' => (int) ($row['partId'] ?? 0),
            ];
        }, array_values($accessories));
    }

    public static function rules(): array
    {
        return [
            'accessories' => ['sometimes', 'array', 'max:50'],
            'accessories.*.lineId' => ['required', 'integer', 'min:1', 'distinct'],
            'accessories.*.qty' => ['required', 'decimal:0,3', 'min:0.001', 'max:999999.999'],
            'accessories.*.amount' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'accessories.*.vatRate' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
        ];
    }
}
