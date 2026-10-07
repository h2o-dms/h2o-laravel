<?php

namespace App\Integrations\DocuSign;

use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;
use setasign\Fpdi\PdfParser\StreamReader;

final class SignatureDocumentPdf
{
    public function appendSignaturePage(string $content, string $name): array
    {
        File::ensureDirectoryExists(storage_path('framework/cache/mpdf'));
        $pdf = new Mpdf(['format' => 'A4', 'tempDir' => storage_path('framework/cache/mpdf')]);
        $pages = $pdf->setSourceFile(StreamReader::createByString($content));
        for ($page = 1; $page <= $pages; $page++) {
            if ($page > 1) {
                $pdf->AddPage();
            }
            $pdf->UseTemplate($pdf->importPage($page));
        }
        $pdf->AddPage();
        $pdf->WriteHTML('<h2>Service invoice acknowledgement</h2><p>Customer: '.htmlspecialchars($name, ENT_QUOTES, 'UTF-8').'</p><p>Please sign below to acknowledge the preceding service invoice.</p>');

        return ['content' => $pdf->Output('', 'S'), 'page' => $pages + 1];
    }
}
