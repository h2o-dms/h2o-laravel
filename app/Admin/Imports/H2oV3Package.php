<?php

namespace App\Admin\Imports;

use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use JsonException;
use ZipArchive;

final class H2oV3Package
{
    public const MODULES = [
        'dealer' => 'userId', 'contacts' => 'custId', 'suppliers' => 'supId', 'costs' => 'costId',
        'lists' => 'listId', 'finance' => 'finId', 'vat' => 'vatId', 'customfields' => 'fieldId',
        'keyboards' => 'boardId', 'parts' => 'partId', 'stock' => 'carId', 'jobcards' => 'jobId',
        'mechanics' => 'mechId', 'events' => 'eventId', 'clock' => 'clockId',
    ];

    public function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->invalid('The file is not a readable ZIP package.');
        }
        $modules = [];
        $warnings = [];
        $bytes = 0;
        try {
            if ($zip->numFiles > 500) {
                $this->invalid('The package contains too many files (maximum 500).');
            }
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $info = $zip->statIndex($index);
                $name = str_replace('\\', '/', $info['name']);
                if (str_starts_with($name, '/') || preg_match('~(^|/)\.\.(/|$)|^[A-Za-z]:~', $name)) {
                    $this->invalid('The package contains an unsafe file path.');
                }
                $bytes += (int) $info['size'];
                if ($bytes > 64 * 1024 * 1024 || $info['size'] > 20 * 1024 * 1024) {
                    $this->invalid('The expanded package exceeds the import size limit.');
                }
                if (str_ends_with($name, '/')) {
                    continue;
                }
                $filename = basename($name);
                $module = pathinfo($filename, PATHINFO_FILENAME);
                $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if ($extension !== 'json') {
                    if (! in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'], true)) {
                        $this->invalid('Only H2O JSON files and image/PDF attachments are accepted.');
                    }
                    $warnings[] = 'Attachments are retained in the original package; referenced URLs are not downloaded.';

                    continue;
                }
                if (in_array($module, ['map', 'cleanup', 'part-discounts', 'part-categories', 'part-family-codes'], true)) {
                    $warnings[] = $filename.' is retained in the original package for reference.';

                    continue;
                }
                if (! array_key_exists($module, self::MODULES) || isset($modules[$module])) {
                    $this->invalid('Unexpected or duplicate JSON file: '.$filename);
                }
                try {
                    $data = json_decode($zip->getFromIndex($index), true, 128, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    $this->invalid($filename.' contains invalid JSON.');
                }
                if (! is_array($data)) {
                    $this->invalid($filename.' must contain an object or array.');
                }
                $rows = $module === 'dealer' ? [$data] : array_values($data);
                if (count($rows) > 30000) {
                    $this->invalid($filename.' exceeds 30,000 records.');
                }
                $ids = [];
                foreach ($rows as $number => $row) {
                    if (! is_array($row)) {
                        $this->invalid($filename.' contains a non-object record.');
                    }
                    $id = $row[self::MODULES[$module]] ?? null;
                    // Old clock/events/customfield exports may omit their own ID; their parent links remain validated.
                    if ($id === null && in_array($module, ['clock', 'events', 'customfields'], true)) {
                        $id = 'row-'.$number;
                    }
                    if (! is_scalar($id) || (! str_starts_with((string) $id, 'row-') && (filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1)) || isset($ids[$id])) {
                        $this->invalid($filename.' has a missing or duplicated source ID at record '.($number + 1).'.');
                    }
                    $ids[$id] = true;
                    $this->validateRecord($module, $row, $filename.' record '.($number + 1));
                }
                $modules[$module] = $rows;
            }
        } finally {
            $zip->close();
        }
        if (! $modules) {
            $this->invalid('No supported H2O V3 data files were found.');
        }
        $this->validateReferences($modules);
        $warnings[] = 'Existing records are preserved. Source IDs are remapped to new records for the selected dealer.';
        $warnings[] = 'Imported users are archived until an administrator enables access and sets a password. No emails or integration requests are sent.';
        $warnings[] = 'Historical invoices receive unique invoice numbers. Original sale and job card numbers are retained in the document reference.';
        $warnings[] = 'The destination dealer logo is preserved. Upload a replacement through Dealer Info after importing.';

        return ['modules' => $modules, 'preview' => ['counts' => array_map('count', $modules), 'warnings' => array_values(array_unique($warnings)), 'records' => array_sum(array_map('count', $modules))]];
    }

    private function validateReferences(array $modules): void
    {
        $ids = [];
        foreach ($modules as $kind => $rows) {
            foreach ($rows as $row) {
                $ids[$kind][(string) ($row[self::MODULES[$kind]] ?? '')] = true;
            }
        }
        foreach ($modules['dealer'] ?? [] as $row) {
            $ids['users'][(string) $row['userId']] = true;
            foreach ($row['users'] ?? [] as $user) {
                $ids['users'][(string) $user['userId']] = true;
            }
        }
        $check = function (string $kind, mixed $id, string $location) use ($ids): void {
            if ($id && (int) $id !== 0 && ! isset($ids[$kind][(string) $id])) {
                $this->invalid($location.' references '.$kind.' ID '.$id.' missing from this package.');
            }
        };
        foreach ($modules['stock'] ?? [] as $row) {
            if (trim((string) ($row['carRegistration'] ?? '')) === '' || trim((string) ($row['carMake'] ?? '')) === '' || trim((string) ($row['carModel'] ?? '')) === '') {
                $this->invalid('Stock requires registration, make and model.');
            }
            foreach (['carSupplier' => 'suppliers', 'carVatType' => 'vat', 'carStockList' => 'lists', 'carKeyBoard' => 'keyboards'] as $field => $kind) {
                $check($kind, $row[$field] ?? null, 'Stock '.$row['carId']);
            }
            foreach ($row['sale'] ?? [] as $sale) {
                $check('contacts', $sale['saleCustomer'] ?? null, 'Vehicle sale');
                $check('users', $sale['saleSalesman'] ?? null, 'Vehicle sale');
                $check('stock', $sale['saleTradeCar'] ?? null, 'Vehicle sale');
                $check('vat', $sale['saleVatId'] ?? null, 'Vehicle sale');
                $check('finance', $sale['saleFinance'] ?? null, 'Vehicle sale');
            }
            foreach ($row['costs'] ?? [] as $cost) {
                $check('costs', $cost['appCost'] ?? null, 'Stock applied cost');
            }
        }
        foreach ($modules['jobcards'] ?? [] as $row) {
            $check('contacts', data_get($row, 'jobStoredDetails.customer.id'), 'Job card');
            $check('users', $row['jobTechnician'] ?? null, 'Job card technician');
            foreach ($row['lines'] ?? [] as $line) {
                $check(str_contains(strtolower($line['lineType'] ?? ''), 'parts') ? 'parts' : 'costs', $line['lineTypeId'] ?? null, 'Job card line');
            }
        }
        foreach ($modules['events'] ?? [] as $row) {
            $check('jobcards', $row['eventJob'] ?? null, 'Schedule event');
            $check('mechanics', $row['eventUser'] ?? null, 'Schedule event');
        }
        foreach ($modules['clock'] ?? [] as $row) {
            $check('jobcards', $row['clockJob'] ?? null, 'Time log');
            $check('mechanics', $row['clockMechanic'] ?? null, 'Time log');
        }
    }

    public function validateDestination(Dealer $dealer, array $modules): void
    {
        foreach ($modules['stock'] ?? [] as $row) {
            if (isset($row['carStockNumber']) && Vehicle::query()->where('dealer_id', $dealer->id)->where('stock_number', $row['carStockNumber'])->exists()) {
                $this->invalid('A vehicle with stock number '.$row['carStockNumber'].' already exists for this dealer.');
            }
        }
        foreach ($modules['jobcards'] ?? [] as $row) {
            if (isset($row['jobNumber']) && JobCard::query()->where('dealer_id', $dealer->id)->where('number', $row['jobNumber'])->exists()) {
                $this->invalid('Job card number '.$row['jobNumber'].' already exists for this dealer.');
            }
        }
        foreach ($modules['parts'] ?? [] as $row) {
            if (Part::query()->where('dealer_id', $dealer->id)->where('code', $row['partNumber'])->exists()) {
                $this->invalid('Part code '.$row['partNumber'].' already exists for this dealer.');
            }
        }
        $emails = [];
        foreach ($modules['dealer'] ?? [] as $row) {
            foreach ([$row, ...($row['users'] ?? [])] as $user) {
                $email = trim((string) ($user['userEmail'] ?? ''));
                if ($email !== '' && (isset($emails[mb_strtolower($email)]) || User::query()->where('email', $email)->exists())) {
                    $this->invalid('An imported user email already exists. Resolve the duplicate before importing.');
                }
                $emails[mb_strtolower($email)] = true;
            }
        }
    }

    private function validateRecord(string $module, array $row, string $location): void
    {
        $objects = match ($module) {
            'dealer' => ['userDetails'], 'contacts' => ['custDetails', 'custGDPR', 'custComms', 'custCustomFields'],
            'stock' => ['carDetails', 'carCustomFields'], 'jobcards' => ['jobStoredDetails', 'jobNextService'],
            'customfields' => ['fieldData'], 'keyboards' => ['boardNumbers'], default => [],
        };
        $lists = match ($module) {
            'dealer' => ['users'], 'stock' => ['sale', 'costs'], 'jobcards' => ['lines', 'faults', 'notes'], default => [],
        };
        foreach ([...$objects, ...$lists] as $field) {
            if (isset($row[$field]) && ! is_array($row[$field])) {
                $this->invalid($location.' requires an array or object for '.$field.'.');
            }
        }
        foreach ($lists as $field) {
            foreach ($row[$field] ?? [] as $child) {
                if (! is_array($child)) {
                    $this->invalid($location.' contains an invalid '.$field.' record.');
                }
            }
        }
        $required = match ($module) {
            'dealer' => ['userName'], 'suppliers' => ['supName'], 'costs' => ['costTitle'], 'lists' => ['listTitle'],
            'finance' => ['finCompany'], 'vat' => ['vatTitle'], 'customfields' => ['fieldName'],
            'keyboards' => ['boardTitle'], 'parts' => ['partNumber', 'partDescription'], 'mechanics' => ['mechName'],
            default => [],
        };
        foreach ($required as $field) {
            if (! is_string($row[$field] ?? null) || trim($row[$field]) === '' || mb_strlen($row[$field]) > 255) {
                $this->invalid($location.' requires a valid '.$field.'.');
            }
        }
        if ($module === 'contacts' && trim((string) ($row['custFirstName'] ?? '').' '.($row['custLastName'] ?? '')) === '') {
            $this->invalid($location.' requires a customer name.');
        }
        $numeric = ['costAmount', 'costVAT', 'vatRate', 'partStock', 'partCostPrice', 'partExVATPrice', 'partRetailVAT', 'partServiceVAT', 'carPurchasePrice', 'carVAT', 'carStickerPrice', 'carFinanceOwed', 'carProvision', 'saleInvoice', 'saleVAT', 'saleNet', 'saleMargin', 'saleNetInvoice', 'appAmount', 'appVAT', 'jobTotal', 'lineCost', 'lineVAT', 'lineQuantity', 'lineDiscount'];
        $walk = function (array $data) use (&$walk, $numeric, $location): void {
            foreach ($data as $field => $value) {
                if (is_array($value)) {
                    $walk($value);
                } elseif (in_array($field, $numeric, true) && (! is_numeric($value) || ! is_finite((float) $value) || abs((float) $value) > 99999999.99)) {
                    $this->invalid($location.' has an invalid numeric '.$field.'.');
                }
            }
        };
        $walk($row);
        $dateFields = match ($module) {
            'stock' => ['carDateBought'], 'jobcards' => ['jobDate'], 'events' => ['eventStart'], 'clock' => ['clockStart'], default => [],
        };
        foreach ($dateFields as $field) {
            if (empty($row[$field]) || ! is_string($row[$field]) || str_starts_with($row[$field], '0000-00-00')) {
                $this->invalid($location.' requires a transaction date ('.$field.').');
            }
            try {
                Carbon::parse($row[$field]);
            } catch (\Throwable) {
                $this->invalid($location.' has an invalid transaction date ('.$field.').');
            }
        }
        if ($module === 'stock') {
            foreach ($row['sale'] ?? [] as $sale) {
                if (! is_array($sale) || empty($sale['saleCustomer']) || empty($sale['saleDate']) || ! isset($sale['saleInvoice'], $sale['saleVAT'])) {
                    $this->invalid($location.' contains an incomplete historical sale.');
                }
                if (isset($sale['saleCosts']) && ! is_array($sale['saleCosts'])) {
                    $this->invalid($location.' contains invalid historical sale costs.');
                }
                foreach ($sale['saleCosts'] ?? [] as $cost) {
                    if (! is_array($cost) || ! isset($cost[1], $cost[2])) {
                        $this->invalid($location.' contains an incomplete historical sale cost.');
                    }
                    foreach ([$cost[1], $cost[2]] as $amount) {
                        if (! is_numeric($amount) || ! is_finite((float) $amount) || abs((float) $amount) > 99999999.99) {
                            $this->invalid($location.' contains an invalid historical sale cost amount.');
                        }
                    }
                }
                try {
                    Carbon::parse($sale['saleDate']);
                } catch (\Throwable) {
                    $this->invalid($location.' contains an invalid sale date.');
                }
            }
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['package' => $message]);
    }
}
