<?php

namespace App\Documents;

use App\DealerInfo\DealerAssetStorage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;

final class CommercialInvoicePdf
{
    public function render(array $invoices): string
    {
        File::ensureDirectoryExists(storage_path('framework/cache/mpdf'));
        $pdf = new Mpdf(['format' => 'A4', 'tempDir' => storage_path('framework/cache/mpdf'), 'margin_top' => 12, 'margin_bottom' => 18]);
        $pdf->SetHTMLFooter('<div style="text-align:right;font-size:9px">Page {PAGENO} / {nbpg}</div>');
        $logos = [];
        foreach ($invoices as $index => $invoice) {
            if ($index > 0) {
                $pdf->AddPage();
            }
            $dealer = $invoice['dealer'];
            if (! array_key_exists($dealer->id, $logos)) {
                $logos[$dealer->id] = null;
                $asset = app(DealerAssetStorage::class)->logo($dealer);
                if ($asset && Storage::disk($asset['disk'])->size($asset['path']) <= 2 * 1024 * 1024) {
                    $bytes = Storage::disk($asset['disk'])->get($asset['path']);
                    $info = @getimagesizefromstring($bytes);
                    if ($info && in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif'], true)) {
                        $logos[$dealer->id] = 'data:'.$info['mime'].';base64,'.base64_encode($bytes);
                    }
                }
            }
            $pdf->WriteHTML(view('documents.commercial-invoice', ['invoice' => $invoice, 'logo' => $logos[$dealer->id]])->render());
        }

        return $pdf->Output('', 'S');
    }
}
