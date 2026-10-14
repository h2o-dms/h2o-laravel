<?php

namespace App\Documents;

use App\Models\Dealer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;

final class Vrt17Pdf
{
    public function render(Dealer $dealer, string $tan, array $data): string
    {
        File::ensureDirectoryExists(storage_path('framework/cache/mpdf'));
        $pdf = new Mpdf(['format' => 'A4', 'tempDir' => storage_path('framework/cache/mpdf'), 'margin_left' => 7, 'margin_right' => 7]);
        $pdf->AddPage('P');
        $pages = $pdf->setSourceFile(resource_path('pdf-templates/form-vrt17.pdf'));
        $pdf->UseTemplate($pdf->importPage($pages));
        $pdf->SetFont('dejavusans', '', 12);
        foreach ([[95, 29, $dealer->name], [26, 39, $tan], [150, 39, CarbonImmutable::parse($data['range']['to'])->format('d/m/Y')], [27, 233, now(config('h2o.display_timezone'))->format('d/m/Y')]] as [$x, $y, $text]) {
            $pdf->SetXY($x, $y);
            $pdf->Cell(55, 6, (string) $text);
        }
        $pdf->SetFont('dejavusans', 'B', 18);
        foreach (['Opening Stock' => 91, 'Received Stock' => 108.5, 'Delivered Stock' => 132, 'Closing Stock' => 152] as $group => $y) {
            $pdf->SetXY(73, $y);
            $pdf->Cell(20, 6, (string) $data['counts'][$group], 0, 0, 'C');
        }
        foreach ($data['groups'] as $title => $rows) {
            $pdf->AddPage('L', '', '', '', '', 7, 7, 10, 10);
            $pdf->WriteHTML(view('reports.vrt17-annex', ['title' => $title, 'rows' => $rows, 'range' => $data['range']])->render());
        }

        return $pdf->Output('', 'S');
    }
}
