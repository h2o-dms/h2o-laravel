<?php

namespace App\StockChecks;

use Illuminate\Validation\ValidationException;
use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class StockCheckReport
{
    public const FLAGS = ['missing_stock' => ['RED', 'FFE6E6'], 'wrong_lender' => ['ORANGE', 'FFF0DC'], 'matched' => ['GREEN', 'E6FFE6'], 'no_lender' => ['BLUE', 'DCF0FF']];

    public const COLUMNS = ['Flag', 'Stock No', 'Description', 'Vehicle Reg', 'Chassis', 'Stock List', 'Note', 'Stock Balance'];

    public function download(array $rows, string $format)
    {
        $filename = 'stock-reconciled-'.now()->toDateString().'.'.$format;
        if (count($rows) > ($format === 'pdf' ? 2000 : 5000)) {
            throw ValidationException::withMessages(['format' => 'This report is too large. Filter the results or use Download CSV.']);
        }
        if ($format === 'pdf') {
            return response($this->pdf($rows))->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="'.$filename.'"')->header('Cache-Control', 'private, no-store');
        }

        return response()->streamDownload(function () use ($rows): void {
            $book = new Spreadsheet;
            try {
                $sheet = $book->getActiveSheet()->setTitle('Reconciled');
                $data = [[...self::COLUMNS, 'Days In Stock', 'Odometer', 'Colour'], ...array_map(fn ($row) => [...$this->cells($row), $row['days_in_stock'], $row['odometer'], $row['colour']], $rows)];
                foreach ($data as $index => $cells) {
                    foreach ($cells as $column => $value) {
                        $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($column + 1).($index + 1), (string) ($value ?? ''), DataType::TYPE_STRING);
                    }
                    if ($index > 0) {
                        $sheet->getStyle('A'.($index + 1).':K'.($index + 1))->getFill()->setFillType('solid')->getStartColor()->setRGB(self::FLAGS[$rows[$index - 1]['flag']][1]);
                    }
                }
                $sheet->freezePane('A2');
                $sheet->getStyle('A1:K1')->getFont()->setBold(true);
                $sheet->setAutoFilter('A1:K'.count($data));
                foreach (range('A', 'K') as $column) {
                    $sheet->getColumnDimension($column)->setWidth(in_array($column, ['C', 'G']) ? 40 : 20);
                }
                $writer = new Xlsx($book);
                $writer->setPreCalculateFormulas(false);
                $writer->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    private function cells(array $row): array
    {
        return [self::FLAGS[$row['flag']][0], $row['stock_number'], $row['description'], $row['registration'], $row['chassis'], $row['stock_list'],
            $row['note'].($row['ambiguous'] ? ' — Ambiguous match; balance update blocked.' : ''), $row['balance']];
    }

    private function pdf(array $rows): string
    {
        $html = '<h2>Stock Reconciliation Report</h2><table><thead><tr>';
        foreach (self::COLUMNS as $column) {
            $html .= '<th>'.e($column).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr style="background-color:#'.self::FLAGS[$row['flag']][1].'">';
            foreach ($this->cells($row) as $value) {
                $html .= '<td>'.e($value ?? '').'</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        $pdf = new Mpdf(['format' => 'A4-L', 'tempDir' => storage_path('framework/cache/mpdf'), 'default_font' => 'dejavusans', 'default_font_size' => 8]);
        $pdf->WriteHTML('table{border-collapse:collapse;width:100%}th,td{border:1px solid #ccc;padding:3px}th{background:#20a8c1;color:white}');
        $pdf->WriteHTML($html);

        return $pdf->Output('', 'S');
    }
}
