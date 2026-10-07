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

    public function __construct(private LenderFileReader $reader) {}

    public function inventory(int $dealerId): array
    {
        $lists = $this->stock($dealerId)->get()->countBy(fn (Vehicle $vehicle) => $vehicle->category?->name ?: 'None')->sortDesc();

        return ['count' => $lists->sum(), 'stock_lists' => $lists->map(fn ($count, $name) => ['name' => $name, 'count' => $count])->values()->all()];
    }

    private function stock(int $dealerId)
    {
        return Vehicle::query()->forDealer($dealerId)->whereIn('status', self::STATUSES)
            ->with(['extra', 'category' => fn ($query) => $query->forDealer($dealerId)])->orderByDesc('id');
    }

    public function handle(int $dealerId, array $uploads): array
    {
        $lenders = [];
        foreach ($uploads as $upload) {
            $lenders[] = ['name' => trim($upload['lender']), 'aliases' => array_filter(array_map('trim', explode(',', $upload['aliases'] ?? ''))),
                'rows' => $this->read($upload['file'])];
        }
        $stock = $this->stock($dealerId)->get();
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
            $candidates = $owned ?: $matches;
            $ambiguous = ($chassis !== '' && count($byChassis[$chassis]) > 1) || count(array_unique(array_column($candidates, 'balance'))) > 1;
            $flag = $owned ? 'matched' : ($matches || ($chassis !== '' && $covered) ? 'wrong_lender' : 'no_lender');
            $note = 'No lender found (tagged "'.$tag.'")';
            if ($owned) {
                $note = 'Reconciled with '.$match['lender'].' CSV';
            } elseif ($matches) {
                $note = 'On '.implode(', ', array_column($matches, 'lender')).' upload but tagged "'.($tag ?: '(blank)').'"';
            } elseif ($flag === 'wrong_lender') {
                $owner = collect($lenders)->first(fn ($lender) => in_array(mb_strtolower($tag), array_map('mb_strtolower', [$lender['name'], ...$lender['aliases']]), true));
                $note = 'Tagged "'.$tag.'" but not found on '.$owner['name'].' CSV';
            }
            $results[] = ['key' => 'vehicle-'.$vehicle->id, 'vehicle_id' => $vehicle->id, 'chassis' => $chassis, 'registration' => $vehicle->registration ?: ($match['registration'] ?? ''),
                'description' => ($match['description'] ?? '') ?: trim($vehicle->make_name.' '.$vehicle->model_name), 'stock_number' => $vehicle->stock_number, 'stock_list' => $tag,
                'lender' => $match['lender'] ?? '', 'flag' => $flag, 'current_balance' => $vehicle->extra?->stocking_balance,
                'balance' => $ambiguous ? null : ($match['balance'] ?? null), 'vehicle_status' => $vehicle->status, 'category_id' => $vehicle->category_id,
                'note' => $note, 'ambiguous' => $ambiguous, 'colour' => $vehicle->extra?->colour ?? '', 'odometer' => $vehicle->extra?->odometer ?? '',
                'days_in_stock' => $vehicle->date_bought ? (int) $vehicle->date_bought->startOfDay()->diffInDays(now()->startOfDay()) : '',
                'can_apply' => ! $ambiguous && $match !== null && $match['balance'] !== null];
        }
        foreach ($lenders as $lender) {
            foreach ($lender['rows'] as $row) {
                if (isset($seen[$row['chassis']])) {
                    continue;
                }
                $results[] = ['key' => 'missing-'.count($results), 'vehicle_id' => null, 'chassis' => $row['chassis'], 'registration' => $row['registration'],
                    'description' => $row['description'], 'stock_number' => '', 'stock_list' => '', 'lender' => $lender['name'], 'flag' => 'missing_stock',
                    'note' => 'On '.$lender['name'].' CSV but missing from stock list', 'ambiguous' => false, 'days_in_stock' => '', 'odometer' => '', 'colour' => '',
                    'current_balance' => null, 'balance' => $row['balance'], 'can_apply' => false];
            }
        }
        $summary = array_fill_keys(['matched', 'wrong_lender', 'missing_stock', 'no_lender', 'ambiguous'], 0);
        foreach ($results as $row) {
            $summary[$row['flag']]++;
            $summary['ambiguous'] += (int) $row['ambiguous'];
        }

        $order = ['missing_stock' => 0, 'wrong_lender' => 1, 'matched' => 2, 'no_lender' => 3];
        usort($results, fn ($first, $second) => $order[$first['flag']] <=> $order[$second['flag']]);

        return ['rows' => $results, 'summary' => $summary, 'uploads' => array_map(fn ($lender) => ['lender' => $lender['name'], 'count' => count($lender['rows'])], $lenders)];
    }

    public static function chassis(?string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim($value ?? '')));
    }

    private function read(UploadedFile $file): array
    {
        $table = $this->reader->rows($file);
        $table->rewind();
        $headers = array_map(fn ($cell) => Str::lower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell), " \t\n\r\0\x0B\"")), $table->current());
        $table->next();
        $find = fn ($pattern) => array_keys(array_filter($headers, fn ($header) => preg_match($pattern, $header)));
        $vin = $find('/chassis|identification|\bvin\b/');
        if (! $vin) {
            throw ValidationException::withMessages(['files' => 'Each file must have a chassis or VIN column.']);
        }
        $balance = $find('/^utilised$/') ?: $find('/^(utilized|stock[ _]?balance|stocking[ _]?balance|outstanding[ _]?balance|balance)$/');
        if (count($balance) > 1) {
            throw ValidationException::withMessages(['files' => 'Keep exactly one balance column in each file.']);
        }
        $description = $find('/description|model/')[0] ?? null;
        $registration = $find('/registration|\breg\b|invoice/')[0] ?? null;
        $acceptance = $find('/acceptance/')[0] ?? null;
        $rows = [];
        $line = 1;
        while ($table->valid()) {
            $cells = $table->current();
            $table->next();
            $line++;
            if (! array_filter($cells, fn ($cell) => trim((string) $cell) !== '')) {
                continue;
            }
            if (count($rows) >= 5000) {
                throw ValidationException::withMessages(['files' => 'Import at most 5,000 vehicles per file.']);
            }
            if (count($cells) > count($headers) && array_filter(array_slice($cells, count($headers)), fn ($cell) => trim((string) $cell) !== '')) {
                throw ValidationException::withMessages(['files' => "Row {$line} has a different number of columns."]);
            }
            $cells = array_slice(array_pad($cells, count($headers), ''), 0, count($headers));
            $raw = (string) $cells[$vin[0]];
            preg_match('/\b[A-HJ-NPR-Z0-9]{17}\b/i', $raw, $vinMatch);
            $chassis = self::chassis($vinMatch[0] ?? $raw);
            if ($chassis === '') {
                continue;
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
                'description' => $this->text((string) ($description === null ? '' : $cells[$description])), 'registration' => $this->text((string) (($registration === null ? '' : $cells[$registration]) ?: ($acceptance === null ? '' : $cells[$acceptance])))];
            if (isset($rows[$chassis]) && $rows[$chassis]['balance'] !== $row['balance']) {
                throw ValidationException::withMessages(['files' => "Row {$line} repeats a chassis with a different balance."]);
            }
            $rows[$chassis] ??= $row;
        }
        if (! $rows) {
            throw ValidationException::withMessages(['files' => 'The file has no vehicle rows.']);
        }

        return array_values($rows);
    }

    private function text(?string $value): string
    {
        $value = trim((string) $value);
        if (strlen($value) >= 2 && str_starts_with($value, '"') && str_ends_with($value, '"')) {
            $value = substr($value, 1, -1);
        }

        return mb_check_encoding($value ?? '', 'UTF-8') ? (string) $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }
}
