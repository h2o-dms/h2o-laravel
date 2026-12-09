<?php

namespace App\Documents;

use App\Models\Contact;
use App\Models\Sale;
use App\Sales\VehicleSaleAccessories;
use Mpdf\Mpdf;

final class VehicleSalePdf
{
    public function salesSheet(Sale $sale): string
    {
        $sale->loadMissing(['dealer', 'vehicle.extra', 'customer', 'salesperson', 'extra.tradeVehicle.extra', 'paymentPartner', 'financial']);
        $pdf = $this->pdf();
        $pages = $pdf->setSourceFile(base_path('resources/pdf-templates/sales-sheet.pdf'));
        $vehicle = $sale->vehicle;
        $trade = $sale->extra?->tradeVehicle;
        $payments = $sale->extra?->invoiced_method ?? [];
        $payments = is_array($payments) ? $payments : [];
        $deposits = $sale->extra?->deposit_payments ?? [];
        $deposit = (float) ($payments['cash deposit'] ?? 0);
        foreach (is_array($deposits) ? $deposits : [] as $payment) {
            $deposit += (float) ($payment['payment'] ?? 0);
        }
        $settlement = (float) ($payments['settlement'] ?? 0);
        $price = (float) ($sale->financial?->invoice_gross ?? $sale->retail_price);
        $tradePrice = (float) ($trade?->purchase_price ?? 0);
        $balance = $price - $tradePrice - $deposit + $settlement;
        $currency = strtoupper((string) ($sale->dealer?->currency ?: 'EUR'));
        $date = $sale->date?->format('d/m/Y') ?? $sale->expected_date?->format('d/m/Y') ?? '';
        $makeModel = trim("{$vehicle->make_name} {$vehicle->model_name}");
        $mileage = trim(($sale->extra?->odometer ?: $vehicle->extra?->odometer ?: '').' '.($sale->extra?->odometer_type ?: $vehicle->extra?->odometer_type ?: ''));

        for ($page = 1; $page <= $pages; $page++) {
            if ($page > 1) {
                $pdf->AddPage();
            }
            $pdf->UseTemplate($pdf->importPage($page));

            if ($page === 1) {
                $fields = [
                    [123, 10.7, $sale->xero_id ?: $sale->financialDocument?->number],
                    [174, 10.7, $date],
                    [30, 16, $vehicle->stock_number],
                    [69, 16, $vehicle->registration],
                    [143, 16, $sale->salesperson?->name ?: $sale->salesperson_name],
                    [39, 23.8, $makeModel],
                    [143, 23.8, $this->contactName($sale)],
                    [43, 31.8, $mileage],
                    [86.5, 31.8, $vehicle->extra?->key_location_text],
                    [78, 98.3, $sale->extra?->warranty_expiry?->format('d/m/Y')],
                    [122, 62.8, $sale->paymentPartner?->name ?: $sale->extra?->payment_method],
                    [151.5, 70.8, $this->money($price + (float) $sale->discount, $currency)],
                    [151.5, 79, $this->money($sale->discount, $currency)],
                    [151.5, 95, $this->money($price, $currency)],
                    [151.5, 103, $this->money($tradePrice, $currency)],
                    [151.5, 111, $this->money($deposit, $currency)],
                    [151.5, 119, $this->money($settlement, $currency)],
                    [151.5, 126.8, $this->money($balance, $currency)],
                    [145, 142.8, $this->money($balance, $currency)],
                    [44, 165, $trade?->reg_book],
                    [40.5, 184.8, $trade?->registration],
                    [40.5, 192.8, $trade ? trim("{$trade->make_name} {$trade->model_name}") : ''],
                    [40.5, 200.8, $trade?->extra?->odometer],
                    [93, 200.8, $trade?->extra?->key_location_text],
                    [40.5, 208.3, $trade?->date_bought?->format('d/m/Y')],
                    [51, 260, $payments['settlement notes'] ?? ''],
                ];
                if ($sale->paymentPartner?->send_invoice === 'on') {
                    $fields = array_merge($fields, [
                        [148, 170, $payments['bank reference number'] ?? ''],
                        [148, 174.7, $this->money($balance, $currency)],
                        [148, 179.3, $payments['term'] ?? ''],
                        [148, 188.8, $this->money($payments['repayment'] ?? 0, $currency)],
                        [148, 193.3, $this->money($sale->finance_subsidy, $currency)],
                        [148, 198.3, $this->money($settlement, $currency)],
                    ]);
                }
                foreach ($fields as [$x, $y, $value]) {
                    $this->text($pdf, $x, $y, $value);
                }
                if ($settlement > 0) {
                    $this->text($pdf, 63.8, 138.5, 'X');
                }
                if ($sale->xero_id) {
                    $this->text($pdf, 48.5, 245.8, 'X');
                }
            } elseif ($page === 2) {
                foreach ([
                    [161, 28, $date],
                    [50, 42, $makeModel],
                    [50, 49.5, $vehicle->registration],
                    [50, 56.5, $mileage],
                    [50, 64, $this->contactName($sale)],
                    [50, 71.5, $this->address($sale->customer)],
                ] as [$x, $y, $value]) {
                    $this->text($pdf, $x, $y, $value, 55, 10);
                }
            }
        }

        return $pdf->Output('', 'S');
    }

    public function simi(Sale $sale): string
    {
        $sale->loadMissing(['dealer', 'vehicle.extra', 'customer', 'extra.tradeVehicle.extra', 'charges', 'financial']);
        $pdf = $this->pdf();
        $vehicle = $sale->vehicle;
        $trade = $sale->extra?->tradeVehicle;
        $contact = $sale->customer;
        $charges = $sale->charges->where('status', 'active')->values()->concat(
            collect(VehicleSaleAccessories::charges($sale->extra?->sale_accessories ?? []))
                ->map(fn ($row) => (object) [...$row, 'description' => ((float) $row['quantity'] !== 1.0 ? (float) $row['quantity'].'x ' : '').$row['description']]),
        );
        $chargeTotal = (float) $charges->sum('gross_amount');
        $price = (float) ($sale->financial?->invoice_gross ?? $sale->retail_price);
        $payments = $sale->extra?->invoiced_method ?? [];
        $payments = is_array($payments) ? $payments : [];
        $deposit = (float) ($payments['cash deposit'] ?? 0);
        foreach (is_array($sale->extra?->deposit_payments) ? $sale->extra->deposit_payments : [] as $payment) {
            $deposit += (float) ($payment['payment'] ?? 0);
        }
        $settlement = (float) ($payments['settlement'] ?? 0);
        $tradePrice = (float) ($trade?->purchase_price ?? 0);

        for ($page = 1; $page <= 6; $page++) {
            if ($page > 1) {
                $pdf->AddPage();
            }
            $pdf->setSourceFile(base_path("resources/pdf-templates/simi-{$page}.pdf"));
            $pdf->UseTemplate($pdf->importPage(1));

            if ($page === 1 || $page === 4) {
                $this->text($pdf, 153, 17, $sale->xero_id ?: $vehicle->stock_number, 30, 12);
                foreach ([
                    [30, 38.5, $sale->dealer?->name],
                    [30, 43, $this->address($sale->dealer?->address, includePostcode: false)],
                    [30, 52.5, $sale->dealer?->contact_number],
                    [30, 62, $sale->dealer?->email],
                    [122, 38.5, $this->contactName($sale)],
                    [122, 42.8, $this->address($contact)],
                    [122, 52.5, $contact?->phone_number ?: $contact?->mobile],
                    [122, 57.1, $contact?->email],
                    [46, 155.7, strtoupper((string) $vehicle->registration)],
                    [46, 160.2, $vehicle->extra?->first_reg?->format('d/m/Y')],
                    [130, 160.2, strtoupper((string) $vehicle->chassis)],
                    [130, 166.7, $vehicle->stock_number],
                ] as [$x, $y, $value]) {
                    $this->text($pdf, $x, $y, $value);
                }
                foreach ([
                    [83.8, $vehicle->make_name],
                    [93.3, $vehicle->model_name],
                    [102.8, $vehicle->extra?->engine],
                    [112.3, $vehicle->extra?->colour],
                    [121.8, $vehicle->trim],
                    [131.3, $vehicle->extra?->fuel],
                ] as [$y, $value]) {
                    $this->text($pdf, 28, $y, $value, 20.5);
                }
                $this->odometer($pdf, 46.7, 169.4, $sale->extra?->odometer ?: $vehicle->extra?->odometer, 4.75);
                $this->text($pdf, ($sale->extra?->odometer_type ?: 'km') === 'km' ? 79.5 : 75, 169.4, 'XX', 3.5, 7);

                foreach ($charges->take(10) as $index => $charge) {
                    $y = 86.7 + $index * 4.72;
                    $this->text($pdf, 51, $y, $charge->description, 32);
                    $this->text($pdf, 83.5, $y, $this->number($charge->gross_amount), 32);
                }
                $this->text($pdf, 83.5, 132.1, $this->number($chargeTotal));

                if ($sale->status === 'sold') {
                    foreach ([
                        [170, 81.7, $price + (float) $sale->discount - $chargeTotal],
                        [170, 86.7, $sale->discount],
                        [170, 91.2, $chargeTotal],
                        [170, 95.8, $price],
                        [170, 124.5, $price - $tradePrice + $settlement - $deposit],
                    ] as [$x, $y, $value]) {
                        $this->text($pdf, $x, $y, $this->number($value), 23);
                    }
                    if ($tradePrice > 0) {
                        foreach ([
                            [142, 100.6, $tradePrice],
                            [170, 110.2, $tradePrice - $settlement],
                            [170, 115, $price - $tradePrice + $settlement],
                        ] as [$x, $y, $value]) {
                            $this->text($pdf, $x, $y, $this->number($value), 23);
                        }
                        if ($settlement > 0) {
                            $this->text($pdf, 142, 105.5, $this->number($settlement), 23);
                        }
                    }
                    if ($deposit > 0) {
                        $this->text($pdf, 170, 119.7, $this->number($deposit), 23);
                    }
                    $this->text($pdf, 101.5, 143.5, $sale->extra?->payment_method, 80);
                }
            } elseif (($page === 2 || $page === 5) && $trade) {
                $this->text($pdf, 152, 17, $trade->stock_number, 30, 12);
                foreach ([
                    [29, 38, $trade->make_name, 44], [89, 38, $trade->model_name, 44],
                    [150, 38, $trade->extra?->colour, 38.5], [31, 42.7, $trade->registration, 42.5],
                    [97, 42.7, $trade->extra?->first_reg?->format('d/m/Y'), 36],
                    [91, 47.5, $trade->chassis, 42],
                    [19, 215.2, $trade->stock_number, 26], [48, 215.2, $trade->date_bought?->format('d/m/Y'), 25],
                    [76, 215.2, $sale->salesperson?->name ?: $sale->salesperson_name, 26],
                ] as [$x, $y, $value, $width]) {
                    $this->text($pdf, $x, $y, $value, $width);
                }
                $this->odometer($pdf, 61.9, 84.9, $trade->extra?->odometer, 4.7);
                $this->text($pdf, ($trade->extra?->odometer_type ?: 'km') === 'km' ? 94.8 : 90.2, 84.9, 'XX', 3.5, 7);
                if ($sale->status === 'sold') {
                    $this->text($pdf, 80, 130.7, $this->number($tradePrice + (float) $sale->discount), 27);
                    $this->text($pdf, 80, 135.4, $this->number($sale->discount), 27);
                    $this->text($pdf, 80, 140.2, $this->number($tradePrice), 27);
                }
            } elseif (($page === 3 || $page === 6) && $trade) {
                $this->text($pdf, 152, 17, $trade->stock_number, 30, 12);
            }
        }

        return $pdf->Output('', 'S');
    }

    private function pdf(): Mpdf
    {
        return new Mpdf([
            'format' => 'A4',
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
            'tempDir' => storage_path('framework/cache/mpdf'),
        ]);
    }

    private function text(Mpdf $pdf, float $x, float $y, mixed $value, float $width = 70, int $size = 8): void
    {
        $value = trim(strip_tags((string) ($value ?? '')));
        if ($value === '') {
            return;
        }
        $pdf->SetFont('Helvetica', '', $size);
        for ($fit = $size; $fit > 6 && $pdf->GetStringWidth($value) > $width; $fit -= 0.5) {
            $pdf->SetFont('Helvetica', '', $fit - 0.5);
        }
        while (mb_strlen($value) > 1 && $pdf->GetStringWidth($value) > $width) {
            $value = mb_substr(rtrim($value, '…'), 0, -1).'…';
        }
        $pdf->SetXY($x, $y);
        $pdf->Cell($width, 4, mb_strimwidth($value, 0, 90, '…'));
    }

    private function odometer(Mpdf $pdf, float $x, float $y, mixed $value, float $boxWidth): void
    {
        $value = (string) $value;
        if (ctype_digit($value) && strlen($value) <= 6) {
            foreach (str_split($value) as $index => $digit) {
                $this->text($pdf, $x + $index * $boxWidth, $y, $digit, 3);
            }
        } else {
            $this->text($pdf, $x, $y, $value, 6 * $boxWidth - 2.5);
        }
    }

    private function number(mixed $value): string
    {
        return number_format((float) $value, 2, '.', ',');
    }

    private function money(mixed $value, string $currency): string
    {
        $value = (float) $value;

        return $value > 0 ? ($currency === 'GBP' ? '£' : '€').' '.$this->number($value) : '';
    }

    private function contactName(Sale $sale): string
    {
        $contact = $sale->customer;

        return trim((string) ($contact?->name ?: trim("{$contact?->first_name} {$contact?->last_name}") ?: $sale->customer_name));
    }

    private function address(Contact|array|null $source, bool $includePostcode = true): string
    {
        $address = $source instanceof Contact ? $source->address : $source;
        $address = is_array($address) ? $address : [];

        return implode(', ', array_filter(array_map(fn ($value) => trim((string) $value), [
            $address['address line 1'] ?? $address['line_1'] ?? null,
            $address['address line 2'] ?? $address['line_2'] ?? null,
            $address['town'] ?? null,
            $address['county'] ?? null,
            $includePostcode ? ($address['postcode'] ?? null) : null,
        ])));
    }
}
