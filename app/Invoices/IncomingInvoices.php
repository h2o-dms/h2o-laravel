<?php

namespace App\Invoices;

use App\Integrations\XeroAccountingClient;
use App\Jobs\CombineSupplierInvoicePdf;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\OverheadTransaction;
use App\Models\PartPurchase;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Models\XeroSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

final class IncomingInvoices
{
    public const MAX_BYTES = 10_000_000;

    public const TYPES = [
        'vehicle-invoice' => 'Vehicle purchase invoice',
        'vehicle-credit' => 'Vehicle supplier credit note',
        'parts-invoice' => 'Parts purchase invoice',
        'parts-credit' => 'Parts supplier credit note',
        'transaction-invoice' => 'Transaction purchase invoice',
    ];

    public function canReview(User $user, ?string $type = null): bool
    {
        if ($user->hasOperationalPermission(['administrator', 'accounts'])) {
            return true;
        }

        return $user->hasOperationalPermission('parts manager') && ($type === null || str_starts_with($type, 'parts-'));
    }

    public function canPost(User $user, string $type): bool
    {
        return $this->canReview($user, $type) && match ($type) {
            'vehicle-invoice', 'vehicle-credit' => $user->can('create', Vehicle::class),
            'parts-invoice', 'parts-credit' => $user->can('create', PartPurchase::class),
            'transaction-invoice' => $user->can('create', OverheadTransaction::class),
            default => false,
        };
    }

    public function rows(int $dealer): Builder
    {
        return DB::table('incoming_invoices')->where('dealer_id', $dealer);
    }

    public function visible(User $user): bool
    {
        return $this->canReview($user) && Schema::hasTable('invoice_inboxes')
            && (DB::table('invoice_inboxes')->where('dealer_id', $user->dealer_id)->where('enabled', true)->exists()
                || $this->rows($user->dealer_id)->exists());
    }

    public function attachToXero(FinancialDocument $document, XeroSync $sync, ?string $token = null): void
    {
        if ($sync->status !== 'synced' || ! Schema::hasTable('incoming_invoices')) {
            return;
        }
        $query = $this->rows($document->dealer_id)->where('status', 'approved')->whereNull('xero_attachment_at')
            ->whereNotNull('source_pdf');
        if ($document->source_type === 'vehicle_purchase') {
            $vehicleId = VehiclePurchaseBill::query()->forDealer($document->dealer_id)->whereKey($document->source_id)->value('vehicle_id');
            $query->where('type', 'vehicle-invoice')->where('record_id', $vehicleId);
        } else {
            $query->where('financial_document_id', $document->id);
        }
        $invoice = $query->select(['id', 'xero_id', 'xero_tenant'])
            ->selectRaw('CASE WHEN LENGTH(combined_pdf) BETWEEN 1 AND ? THEN combined_pdf ELSE source_pdf END AS attachment_pdf', [self::MAX_BYTES])
            ->first();
        if (! $invoice || ($invoice->xero_tenant && $invoice->xero_tenant !== $sync->tenant_id)
            || ($invoice->xero_id && $invoice->xero_id !== $sync->remote_id)) {
            return;
        }

        $row = $this->rows($document->dealer_id)->where('id', $invoice->id);
        try {
            app(XeroAccountingClient::class)->attachSupplierPdf($document->dealer_id, $sync->tenant_id, $sync->endpoint,
                $sync->remote_id, "supplier-invoice-{$invoice->id}.pdf", $invoice->attachment_pdf, $token);
            $row->update(['financial_document_id' => $document->id, 'xero_id' => $sync->remote_id, 'xero_tenant' => $sync->tenant_id,
                'xero_attachment_at' => now('UTC'), 'xero_attachment_failed' => false]);
        } catch (Throwable $exception) {
            $row->update(['financial_document_id' => $document->id, 'xero_id' => $sync->remote_id, 'xero_tenant' => $sync->tenant_id,
                'xero_attachment_failed' => true]);
            logger()->warning('Xero supplier PDF upload failed.', ['invoice_id' => $invoice->id, 'failure' => $exception::class]);
        }
    }

    public function receive(int $dealer, string $filename, string $pdf, ?string $folder, bool $fromMailbox, ?string $recipient = null): bool
    {
        $filename = mb_substr(basename(str_replace('\\', '/', $filename)), 0, 255);
        $valid = str_starts_with($pdf, '%PDF-');
        if (! $valid && ! str_ends_with(strtolower($filename), '.pdf')) {
            return false;
        }
        $issue = match (true) {
            ! $valid => 'The attachment is not a readable PDF.',
            strlen($pdf) > self::MAX_BYTES => 'The PDF exceeds 10 MB. The original is in the mailbox.',
            default => null,
        };
        $fingerprint = hash('sha256', $pdf);

        return DB::transaction(function () use ($dealer, $folder, $fromMailbox, $filename, $pdf, $issue, $fingerprint, $recipient): bool {
            $inbox = DB::table('invoice_inboxes')->where('dealer_id', $dealer)->where('enabled', true)->lockForUpdate()->first();
            if (! $inbox || ($fromMailbox && ($inbox->folder !== $folder || ($recipient !== null && $inbox->address !== $recipient)))
                || ! Dealer::query()->whereKey($dealer)->where('status', 'active')->exists()) {
                return false;
            }
            if ($this->rows($dealer)->where('fingerprint', $fingerprint)->exists()) {
                return false;
            }

            return $this->rows($dealer)->insert([
                'dealer_id' => $dealer, 'fingerprint' => $fingerprint, 'filename' => $filename ?: 'invoice.pdf',
                'source_pdf' => $issue ? null : $pdf, 'status' => $issue ? 'failed' : 'queued', 'issue' => $issue,
            ]);
        });
    }

    public function prefill(Request $request, string $type): ?array
    {
        $id = $request->integer('incoming_invoice');
        if ($id <= 0) {
            return null;
        }

        abort_unless($this->canPost($request->user(), $type), 403);
        $row = $this->rows($request->user()->dealer_id)
            ->where('id', $id)->where('type', $type)->where('status', 'review')->where('manual_review', false)
            ->whereNotNull('source_pdf')
            ->first(['id', 'filename', 'revision', 'draft']) ?? abort(404);

        return [
            'id' => (int) $row->id, 'filename' => $row->filename, 'revision' => (int) $row->revision,
            'review_url' => route('app.incoming-invoices.show', $row->id),
            'pdf_url' => route('app.incoming-invoices.pdf', $row->id),
            'vehicle_vat_url' => $type === 'vehicle-invoice' ? route('app.incoming-invoices.vehicle-vat', $row->id) : null,
            'draft' => json_decode($row->draft ?? '', true) ?: [],
        ];
    }

    public function post(Request $request, string $type, callable $post, ?int $supplierId = null): Model
    {
        $link = $request->validate([
            'incoming_invoice_id' => ['nullable', 'integer', 'min:1'],
            'incoming_invoice_revision' => ['required_with:incoming_invoice_id', 'nullable', 'integer', 'min:0'],
        ]);
        if (! isset($link['incoming_invoice_id'])) {
            return $post();
        }

        $user = $request->user();
        abort_unless($this->canPost($user, $type), 403);

        $record = DB::transaction(function () use ($request, $post, $type, $link, $user, $supplierId): Model {
            DB::table('invoice_inboxes')->where('dealer_id', $user->dealer_id)->lockForUpdate()->first();
            $query = $this->rows($user->dealer_id)->where('id', $link['incoming_invoice_id']);
            $invoice = (clone $query)->whereNotNull('source_pdf')->lockForUpdate()->first(['type', 'status', 'revision', 'manual_review']) ?? abort(404);
            if ($invoice->type !== $type || $invoice->status !== 'review' || $invoice->manual_review
                || (int) $invoice->revision !== (int) $link['incoming_invoice_revision']) {
                throw ValidationException::withMessages(['incoming_invoice_id' => 'This invoice changed or has been posted. Reopen it from the inbox.']);
            }

            $supplier = $supplierId ?? $request->integer('supplier_id');
            $reference = trim((string) $request->input($type === 'transaction-invoice' ? 'reference' : 'supplier_reference'));
            if ($reference === '' || $supplier < 1) {
                throw ValidationException::withMessages(['incoming_invoice_id' => 'Select the supplier and enter the supplier document reference before posting.']);
            }
            $referenceKey = hash('sha256', implode('|', [$supplier, $type, mb_strtolower($reference)]));
            if ($this->rows($user->dealer_id)->where('approved_reference', $referenceKey)->exists()) {
                throw ValidationException::withMessages(['incoming_invoice_id' => 'An inbox document with this supplier reference was already posted.']);
            }

            $record = $post();
            if ($type === 'vehicle-credit' && ! $record->wasRecentlyCreated) {
                throw ValidationException::withMessages(['incoming_invoice_id' => 'A supplier credit note is already posted for this vehicle.']);
            }
            $query->update([
                'status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now('UTC'), 'record_id' => $record->id,
                'financial_document_id' => $record->financial_document_id, 'issue' => null,
                'approved_reference' => $referenceKey, 'revision' => $invoice->revision + 1,
            ]);

            return $record;
        });

        try {
            CombineSupplierInvoicePdf::dispatch($user->dealer_id, (int) $link['incoming_invoice_id']);
        } catch (Throwable $exception) {
            logger()->warning('Could not queue the approved supplier PDF.', ['invoice_id' => $link['incoming_invoice_id'], 'failure' => $exception::class]);
        }

        return $record;
    }
}
