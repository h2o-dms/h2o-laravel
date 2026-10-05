<?php

namespace App\StockChecks;

use App\Models\Vehicle;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReconcileStock
{
    public const STATUSES = ['stock', 'awaiting approval', 'booked'];

    public function handle(int $dealerId, array $uploads): array
    {
        $lenders = [];
        foreach ($uploads as $upload) {
            $lenders[] = ['name' => trim($upload['lender']), 'aliases' => array_filter(array_map('trim', explode(',', $upload['aliases'] ?? ''))),
                'rows' => $this->read($upload['file'])];
        }
        $stock = Vehicle::query()->forDealer($dealerId)->whereIn('status', self::STATUSES)->with(['extra', 'category'])->orderBy('id')->get();
        $csvByChassis = [];
        $coveredLists = [];
        foreach ($lenders as $lender) {
            $names = array_map('mb_strtolower', [$lender['name'], ...$lender['aliases']]);
            foreach ($names as $name) {
                $coveredLists[$name] = true;
            }
            foreach ($lender['rows'] as $row) {
                $csvByChassis[$row['chassis']][] = [...$row, 'lender' => $lender['name'], 'names' => $names];
            }
        }
        $byChassis = $stock->groupBy(fn (Vehicle $vehicle): string => self::chassis($vehicle->chassis));
        $results = [];
        $seen = [];
        foreach ($stock as $vehicle) {
            $chassis = self::chassis($vehicle->chassis);
            $seen[$chassis] = true;
            $tag = trim($vehicle->category?->name ?? '');
            $covered = isset($coveredLists[mb_strtolower($tag)]);
            $matches = array_map(fn ($row) => [...$row, 'owns' => in_array(mb_strtolower($tag), $row['names'], true)], $csvByChassis[$chassis] ?? []);
            $owned = array_values(array_filter($matches, fn ($row) => $row['owns']));
            $match = $owned[0] ?? $matches[0] ?? null;
            $ambiguous = ($chassis !== '' && count($byChassis[$chassis]) > 1) || count(array_unique(array_map(fn ($row) => mb_strtolower($row['lender']).'|'.$row['balance'], $matches))) > 1;
            $flag = $ambiguous ? 'ambiguous' : ($owned ? 'matched' : ($matches || $covered ? 'wrong_lender' : 'no_lender'));
            $results[] = ['key' => 'vehicle-'.$vehicle->id, 'vehicle_id' => $vehicle->id, 'chassis' => $chassis, 'registration' => $vehicle->registration,
                'description' => trim($vehicle->make_name.' '.$vehicle->model_name), 'stock_number' => $vehicle->stock_number, 'stock_list' => $tag,
                'lender' => $match['lender'] ?? '', 'flag' => $flag, 'current_balance' => $vehicle->extra?->stocking_balance,
                'balance' => $ambiguous ? null : ($match['balance'] ?? null), 'vehicle_status' => $vehicle->status, 'category_id' => $vehicle->category_id,
                'can_apply' => ! $ambiguous && $match !== null && $match['balance'] !== null];
        }
        foreach ($lenders as $lender) {
            foreach ($lender['rows'] as $row) {
                if (isset($seen[$row['chassis']])) {
                    continue;
                }
                $results[] = ['key' => 'missing-'.count($results), 'vehicle_id' => null, 'chassis' => $row['chassis'], 'registration' => $row['registration'],
                    'description' => $row['description'], 'stock_number' => '', 'stock_list' => '', 'lender' => $lender['name'], 'flag' => 'missing_stock',
                    'current_balance' => null, 'balance' => $row['balance'], 'can_apply' => false];
            }
        }
        $summary = array_fill_keys(['matched', 'wrong_lender', 'missing_stock', 'no_lender', 'ambiguous'], 0);
        foreach ($results as $row) {
            $summary[$row['flag']]++;
        }

        return ['rows' => $results, 'summary' => $summary];
    }

    public static function chassis(?string $value): string
    {
        if (preg_match('/\b[A-HJ-NPR-Z0-9]{17}\b/i', $value ?? '', $match)) {
            return strtoupper($match[0]);
        }

        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim($value ?? '')));
    }

    private function read(UploadedFile $file): array
    {
        $stream = fopen($file->getRealPath(), 'rb');
        if (! $stream) {
            throw ValidationException::withMessages(['files' => 'The CSV could not be read.']);
        }
        try {
            $first = fgets($stream);
            if ($first === false) {
                throw ValidationException::withMessages(['files' => 'The CSV is empty.']);
            }
            $delimiter = count(str_getcsv($first, ';', '"', '')) > count(str_getcsv($first, ',', '"', '')) ? ';' : ',';
            rewind($stream);
            $headers = array_map(fn ($cell) => Str::lower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell))), fgetcsv($stream, 0, $delimiter, '"', ''));
            $find = fn ($pattern) => array_keys(array_filter($headers, fn ($header) => preg_match($pattern, $header)));
            $vin = $find('/chassis|identification|\bvin\b/');
            if (count($vin) !== 1) {
                throw ValidationException::withMessages(['files' => 'Each CSV must have exactly one chassis or VIN column.']);
            }
            $balance = $find('/^(utilised|utilized|stock[ _]?balance|stocking[ _]?balance|outstanding[ _]?balance|balance)$/');
            if (count($balance) > 1) {
                throw ValidationException::withMessages(['files' => 'Keep exactly one balance column in each CSV.']);
            }
            $description = $find('/description|model/')[0] ?? null;
            $registration = $find('/registration|\breg\b|invoice|acceptance/')[0] ?? null;
            $rows = [];
            $line = 1;
            while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                $line++;
                if (! array_filter($cells, fn ($cell) => trim((string) $cell) !== '')) {
                    continue;
                }
                if (count($rows) >= 5000) {
                    throw ValidationException::withMessages(['files' => 'Import at most 5,000 vehicles per file.']);
                }
                if (count($cells) !== count($headers)) {
                    throw ValidationException::withMessages(['files' => "Row {$line} has a different number of columns."]);
                }
                $chassis = self::chassis($cells[$vin[0]]);
                if ($chassis === '') {
                    throw ValidationException::withMessages(['files' => "Row {$line} is missing a chassis number."]);
                }
                $amount = $balance ? trim((string) $cells[$balance[0]]) : '';
                if ($amount !== '') {
                    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/D', $amount)) {
                        $amount = str_replace(',', '', $amount);
                    }
                    if (! preg_match('/^\d+(\.\d{1,2})?$/D', $amount) || (float) $amount > 99999999.99) {
                        throw ValidationException::withMessages(['files' => "Row {$line} has an invalid stock balance."]);
                    }
                    $amount = DecimalMoney::decimal(DecimalMoney::cents($amount));
                }
                $row = ['chassis' => $chassis, 'balance' => $amount === '' ? null : $amount,
                    'description' => $this->text($description === null ? '' : $cells[$description]), 'registration' => $this->text($registration === null ? '' : $cells[$registration])];
                if (isset($rows[$chassis]) && $rows[$chassis]['balance'] !== $row['balance']) {
                    throw ValidationException::withMessages(['files' => "Row {$line} repeats a chassis with a different balance."]);
                }
                $rows[$chassis] = $row;
            }
            if (! $rows) {
                throw ValidationException::withMessages(['files' => 'The CSV has no vehicle rows.']);
            }

            return array_values($rows);
        } finally {
            fclose($stream);
        }
    }

    private function text(?string $value): string
    {
        return mb_check_encoding($value ?? '', 'UTF-8') ? (string) $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }
}
