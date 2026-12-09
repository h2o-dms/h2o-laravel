<?php

namespace App\Jobs;

use App\Models\FinancialDocument;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleSupplierCreditNote;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;
use setasign\Fpdi\PdfParser\StreamReader;

final class CombineSupplierInvoicePdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $dealerId, public readonly int $invoiceId)
    {
        $this->onConnection('reports');
        $this->onQueue('reports');
        $this->afterCommit();
    }

    public function handle(): void
    {
        $query = DB::table('incoming_invoices')->where('dealer_id', $this->dealerId)->where('id', $this->invoiceId)
            ->where('status', 'approved')->whereNull('combined_pdf');
        $invoice = (clone $query)->first(['type', 'filename', 'source_pdf', 'approved_at', 'approved_by', 'financial_document_id', 'record_id']);
        if (! $invoice?->source_pdf) {
            return;
        }

        File::ensureDirectoryExists(storage_path('framework/cache/mpdf'));
        $pdf = new Mpdf(['format' => 'A4', 'tempDir' => storage_path('framework/cache/mpdf')]);
        $pages = $pdf->setSourceFile(StreamReader::createByString($invoice->source_pdf));
        if ($pages < 1 || $pages > 100) {
            return;
        }

        $document = FinancialDocument::query()->forDealer($this->dealerId)->find($invoice->financial_document_id);
        $vehicle = $invoice->type === 'vehicle-invoice'
            ? Vehicle::query()->forDealer($this->dealerId)->find($invoice->record_id) : null;
        $approvedBy = User::query()->where('dealer_id', $this->dealerId)->whereKey($invoice->approved_by)->value('name');
        $notes = $invoice->type === 'vehicle-credit'
            ? VehicleSupplierCreditNote::query()->forDealer($this->dealerId)->whereKey($invoice->record_id)->value('reason') : null;
        $pdf->WriteHTML(view('documents.supplier-invoice-approval', compact('invoice', 'document', 'vehicle', 'approvedBy', 'notes'))->render());
        for ($page = 1; $page <= $pages; $page++) {
            $template = $pdf->importPage($page);
            $size = $pdf->getTemplateSize($template);
            $pdf->AddPageByArray(['orientation' => $size['orientation'], 'newformat' => [$size['width'], $size['height']]]);
            $pdf->useTemplate($template);
        }
        $combined = $pdf->Output('', 'S');
        if (strlen($combined) <= 16_000_000) {
            $query->update(['combined_pdf' => $combined]);
        }
    }
}
