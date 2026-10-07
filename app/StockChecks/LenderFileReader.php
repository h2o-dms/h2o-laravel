<?php

namespace App\StockChecks;

use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use ZipArchive;

final class LenderFileReader
{
    /** @return Generator<int, array> */
    public function rows(UploadedFile $file): Generator
    {
        if (strtolower($file->getClientOriginalExtension()) === 'csv') {
            yield from $this->csv($file);

            return;
        }
        yield from $this->excel($file);
    }

    private function csv(UploadedFile $file): Generator
    {
        $stream = fopen($file->getRealPath(), 'rb');
        try {
            $first = $stream ? fgets($stream) : false;
            if ($first === false) {
                throw ValidationException::withMessages(['files' => 'The CSV is empty or could not be read.']);
            }
            $delimiter = ',';
            foreach ([';', "\t"] as $candidate) {
                if (count(str_getcsv($first, $candidate, '"', '')) > count(str_getcsv($first, $delimiter, '"', ''))) {
                    $delimiter = $candidate;
                }
            }
            rewind($stream);
            while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                yield $cells;
            }
        } finally {
            if ($stream) {
                fclose($stream);
            }
        }
    }

    private function excel(UploadedFile $file): Generator
    {
        $book = null;
        try {
            $type = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'Xlsx' : 'Xls';
            if ($type === 'Xlsx') {
                $this->checkArchive($file->getRealPath());
            }
            $reader = IOFactory::createReader($type);
            $reader->setAllowExternalImages(false);
            if (! $reader->canRead($file->getRealPath())) {
                throw ValidationException::withMessages(['files' => 'The file is not a valid XLS/XLSX workbook.']);
            }
            $info = $reader->listWorksheetInfo($file->getRealPath())[0] ?? null;
            if (! $info || $info['totalRows'] > 5001 || $info['totalColumns'] > 256) {
                throw ValidationException::withMessages(['files' => 'Use a first worksheet with at most 5,000 vehicle rows and 256 columns.']);
            }
            $reader->setLoadSheetsOnly($info['worksheetName']);
            $reader->setReadDataOnly(false);
            $reader->setReadEmptyCells(false);
            $reader->setReadFilter($this->filter([]));
            $book = $reader->load($file->getRealPath());
            $sheet = $book->getSheet(0);
            $headers = [];
            $columns = [];
            for ($column = 1; $column <= $info['totalColumns']; $column++) {
                $letter = Coordinate::stringFromColumnIndex($column);
                $header = (string) $sheet->getCell($letter.'1')->getValue();
                $headers[] = $header;
                if (preg_match('/chassis|identification|\bvin\b|balance|utili[sz]ed|registration|\breg\b|invoice|acceptance|description|model/i', $header)) {
                    $columns[] = $letter;
                }
            }
            $book->disconnectWorksheets();
            yield $headers;
            $reader->setReadFilter($this->filter($columns));
            $book = $reader->load($file->getRealPath());
            $sheet = $book->getSheet(0);
            for ($row = 2; $row <= $info['totalRows']; $row++) {
                $cells = array_fill(0, $info['totalColumns'], '');
                foreach ($columns as $letter) {
                    $cell = $sheet->getCell($letter.$row);
                    // Use the saved result only. Never evaluate formulas supplied by a lender.
                    $value = $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();
                    if (is_numeric($value) && $cell->getDataType() !== DataType::TYPE_STRING) {
                        $value = NumberFormat::toFormattedString($value, $sheet->getStyle($letter.$row)->getNumberFormat()->getFormatCode());
                    }
                    $cells[Coordinate::columnIndexFromString($letter) - 1] = $value ?? '';
                }
                yield $cells;
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['files' => 'The workbook could not be read. Upload an unencrypted XLS/XLSX file or CSV.']);
        } finally {
            $book?->disconnectWorksheets();
        }
    }

    private function filter(array $columns): IReadFilter
    {
        return new class($columns) implements IReadFilter
        {
            public function __construct(private array $columns) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row === 1 || ($row <= 5001 && in_array($columnAddress, $this->columns, true));
            }
        };
    }

    private function checkArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['files' => 'The XLSX file is invalid.']);
        }
        try {
            $size = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $size += ($zip->statIndex($i)['size'] ?? 0);
            }
            if ($zip->numFiles > 1024 || $size > 32 * 1024 * 1024) {
                throw ValidationException::withMessages(['files' => 'The expanded workbook is too large. Export the lender data as CSV.']);
            }
        } finally {
            $zip->close();
        }
    }
}
