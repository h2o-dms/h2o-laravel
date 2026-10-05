<?php

namespace App\Parts\Purchases;

use App\Models\Part;
use App\Models\User;
use App\Models\VatType;
use App\Parts\DecimalQuantity;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PreviewPartPurchaseCsv
{
    public function handle(UploadedFile $file, User $actor): array
    {
        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'The CSV could not be read.']);
        }
        try {
            $firstLine = fgets($stream);
            if ($firstLine === false) {
                throw ValidationException::withMessages(['file' => 'The CSV is empty.']);
            }
            $delimiter = count(str_getcsv($firstLine, ';', '"', '')) > count(str_getcsv($firstLine, ',', '"', '')) ? ';' : ',';
            rewind($stream);
            $header = fgetcsv($stream, 0, $delimiter, '"', '');
            $header = array_map(fn (?string $value): string => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $this->text($value ?? '')))), $header);
            $required = ['part number', 'description', 'quantity', 'unit price', 'extended price'];
            foreach ($required as $column) {
                if (count(array_keys($header, $column, true)) !== 1) {
                    throw ValidationException::withMessages(['file' => "The CSV must contain exactly one {$column} column."]);
                }
            }
            $rates = VatType::query()->forDealer((int) $actor->dealer_id)->where('status', 'active')->where('parts', true)->orderBy('id')->get();
            $purchaseRate = $rates->firstWhere('type', 'purchases')?->rate ?? '23.00';
            $retailRate = $rates->where('type', 'sales')->firstWhere('parts_type', 'retail')?->rate ?? '23.00';
            $serviceRate = $rates->where('type', 'sales')->firstWhere('parts_type', 'service')?->rate ?? '13.50';
            $lines = [];
            $errors = [];
            $record = 1;
            $prices = [];
            while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                $record++;
                if (count(array_filter($row, fn ($value): bool => $value !== null && trim($value) !== '')) === 0) {
                    continue;
                }
                if (count($lines) + count($errors) >= 250) {
                    throw ValidationException::withMessages(['file' => 'Import at most 250 CSV rows per purchase.']);
                }
                if (count($row) !== count($header)) {
                    $errors[] = ['row' => $record, 'message' => 'The number of cells does not match the header. Quote descriptions containing commas.'];

                    continue;
                }
                $cells = array_combine($header, $row);
                $cells = array_map(fn (?string $value): string => $this->text($value ?? ''), $cells);
                $data = [
                    'code' => mb_strtoupper(trim($cells['part number'])), 'name' => trim($cells['description']),
                    'qty' => $this->number($cells['quantity']), 'price' => $this->number($cells['unit price']),
                    'extended' => $this->number($cells['extended price']),
                ];
                $validator = Validator::make($data, [
                    'code' => ['required', 'string', 'max:255'], 'name' => ['required', 'string', 'max:255'],
                    'qty' => ['required', 'decimal:0,3', 'between:0.001,999999.999'],
                    'price' => ['required', 'decimal:0,2', 'between:0,99999999.99'],
                    'extended' => ['required', 'decimal:0,2', 'between:0,999999999999.99'],
                ]);
                if ($validator->fails()) {
                    $errors[] = ['row' => $record, 'message' => implode(' ', $validator->errors()->all())];

                    continue;
                }
                if (isset($prices[$data['code']]) && $prices[$data['code']] !== DecimalMoney::cents($data['price'])) {
                    $errors[] = ['row' => $record, 'message' => 'Repeated part numbers must have the same retail unit price.'];

                    continue;
                }
                $prices[$data['code']] = DecimalMoney::cents($data['price']);
                $matches = Part::query()->forDealer((int) $actor->dealer_id)->where('status', 'active')
                    ->whereRaw('UPPER(TRIM(code)) = ?', [$data['code']])->with('extra')->limit(2)->get();
                if ($matches->count() > 1) {
                    $errors[] = ['row' => $record, 'message' => 'Multiple active parts have this code. Resolve the duplicate before importing.'];

                    continue;
                }
                $part = $matches->first();
                $qty = DecimalQuantity::thousandths($data['qty']);
                $extended = DecimalMoney::cents($data['extended']);
                $cost = intdiv($extended * 1000 + intdiv($qty, 2), $qty);
                if ($cost > 99999999999999) {
                    $errors[] = ['row' => $record, 'message' => 'The unit purchase cost exceeds the supported amount.'];

                    continue;
                }
                $calculated = intdiv($cost * $qty + 500, 1000);
                $lines[] = [
                    'row' => $record, 'part_id' => $part?->getKey(), 'part_code' => $data['code'], 'part_name' => $part?->name ?? $data['name'],
                    'qty' => DecimalQuantity::decimal($qty), 'unit_cost_net' => DecimalMoney::decimal($cost), 'vat_rate' => (string) $purchaseRate,
                    'additional_description' => $data['name'], 'retail_price' => DecimalMoney::decimal($prices[$data['code']]),
                    'new_part' => $part ? null : ['code' => $data['code'], 'name' => $data['name'], 'retail_vat' => (string) $retailRate, 'service_vat' => (string) $serviceRate],
                    'source_net' => DecimalMoney::decimal($extended), 'calculated_net' => DecimalMoney::decimal($calculated),
                    'rounding_difference' => DecimalMoney::decimal($calculated - $extended),
                ];
            }
            if (! $lines && ! $errors) {
                throw ValidationException::withMessages(['file' => 'The CSV has no part rows.']);
            }

            return ['lines' => $lines, 'errors' => $errors];
        } finally {
            fclose($stream);
        }
    }

    private function number(string $value): string
    {
        $value = trim($value);

        return preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/D', $value) ? str_replace(',', '', $value) : $value;
    }

    private function text(string $value): string
    {
        if (str_contains($value, "\0")) {
            throw ValidationException::withMessages(['file' => 'Use a UTF-8 or Windows-1252 CSV without binary characters.']);
        }

        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }
}
