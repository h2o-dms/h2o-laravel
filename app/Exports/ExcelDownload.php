<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExcelDownload
{
    /** @param array<string, iterable<array>> $sheets The first row contains column headings. */
    public static function response(string $filename, array $sheets): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheets): void {
            $book = new Spreadsheet;
            foreach ($sheets as $title => $rows) {
                $sheet = $book->getSheetCount() === 1 && $book->getActiveSheet()->getHighestRow() === 1 && $book->getActiveSheet()->getCell('A1')->getValue() === null
                    ? $book->getActiveSheet() : $book->createSheet();
                $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '-', $title), 0, 31));
                $rowIndex = 1;
                $width = 1;
                foreach ($rows as $row) {
                    $width = max($width, count($row));
                    foreach (array_values($row) as $index => $value) {
                        $sheet->setCellValueExplicit([$index + 1, $rowIndex], $value ?? '', is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                    }
                    $rowIndex++;
                }
                $lastColumn = Coordinate::stringFromColumnIndex($width);
                $sheet->freezePane('A2');
                $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);
                $sheet->getStyle('A1:'.$lastColumn.'1')->getAlignment()->setWrapText(true);
                $sheet->setAutoFilter('A1:'.$lastColumn.max(1, $rowIndex - 1));
                for ($column = 1; $column <= $width; $column++) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setWidth(24);
                }
            }
            $book->setActiveSheetIndex(0);
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }
}
