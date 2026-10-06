<?php

namespace App\Http\Controllers\App;

use App\Documents\CommercialInvoicePdf;
use App\Documents\InvoiceData;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

final class InvoicePdfController extends Controller
{
    public function show(string $type, int $id, InvoiceData $data, CommercialInvoicePdf $pdf)
    {
        $invoice = $data->data($data->resolve($type, $id));

        return response($pdf->render([$invoice]), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="invoice-'.$type.'-'.$id.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function batch(Request $request, InvoiceData $data, CommercialInvoicePdf $pdf)
    {
        $input = $request->validate(['items' => ['required', 'array', 'min:1', 'max:50'], 'items.*.type' => ['required', 'in:document,vehicle_sale,job_card,part_sale,part_purchase'], 'items.*.id' => ['required', 'integer', 'min:1']]);
        $invoices = collect($input['items'])->unique(fn ($item) => $item['type'].':'.$item['id'])->map(fn ($item) => $data->data($data->resolve($item['type'], $item['id'])))->all();

        return response($pdf->render(array_values($invoices)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="invoices.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
