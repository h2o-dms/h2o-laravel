<?php

namespace App\Http\Controllers\App;

use App\Documents\CommercialInvoicePdf;
use App\Documents\InvoiceData;
use App\Documents\VehicleSalePdf;
use App\Http\Controllers\Controller;
use App\Integrations\DocuSign\DocuSignClient;
use App\Integrations\DocuSign\SignatureDocumentPdf;
use App\Integrations\DocuSign\SignatureService;
use App\Models\DocuSignConnection;
use App\Models\Integration;
use App\Models\Sale;
use App\Models\SignatureEnvelope;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

final class DocuSignController extends Controller
{
    public function index(Request $r, DocuSignClient $client)
    {
        abort_unless($this->sourceTypes($r) !== [], 403);
        $types = $this->sourceTypes($r);
        $connection = DocuSignConnection::where('dealer_id', $r->user()->dealer_id)->first();

        return Inertia::render('App/Integrations/DocuSign', ['configured' => $client->configured(), 'can_manage' => Gate::allows('updateAny', Integration::class), 'connection' => $connection ? ['account_name' => $connection->account_name, 'account_id' => $connection->account_id] : null, 'envelopes' => SignatureEnvelope::where('dealer_id', $r->user()->dealer_id)->whereIn('source_type', $types)->latest()->limit(100)->get()->map(fn ($e) => ['id' => $e->id, 'source_type' => $e->source_type, 'source_id' => $e->source_id, 'recipient_email' => $e->recipient_email, 'subject' => $e->subject, 'status' => $e->status, 'sent_at' => $e->sent_at?->toIso8601String(), 'completed_at' => $e->completed_at?->toIso8601String()])->all()]);
    }

    public function connect(Request $r, DocuSignClient $client)
    {
        Gate::authorize('updateAny', Integration::class);
        abort_unless($client->configured(), 422, 'DocuSign OAuth credentials have not been configured.');
        $state = Str::random(64);
        $r->session()->put('docusign.oauth', ['state' => $state, 'dealer_id' => $r->user()->dealer_id, 'expires' => now()->addMinutes(10)->timestamp]);

        return redirect()->away($client->authorizationUrl($state));
    }

    public function callback(Request $r, DocuSignClient $client)
    {
        Gate::authorize('updateAny', Integration::class);
        $state = $r->session()->pull('docusign.oauth');
        abort_unless(is_array($state) && hash_equals($state['state'], (string) $r->input('state')) && (int) $state['dealer_id'] === (int) $r->user()->dealer_id && $state['expires'] >= now()->timestamp, 403);
        if ($r->input('error')) {
            return redirect()->route('app.docusign.index')->with('error', 'DocuSign connection was not authorized.');
        }$data = $r->validate(['code' => 'required|string|max:2048']);
        try {
            $client->connect($r->user()->dealer_id, $data['code']);
        } catch (\Throwable $e) {
            return redirect()->route('app.docusign.index')->with('error', 'DocuSign could not be connected. Check the integration configuration and try again.');
        }

        return redirect()->route('app.docusign.index')->with('status', 'DocuSign connected.');
    }

    public function disconnect(Request $r)
    {
        Gate::authorize('updateAny', Integration::class);
        DocuSignConnection::where('dealer_id', $r->user()->dealer_id)->delete();

        return back()->with('status', 'DocuSign disconnected locally.');
    }

    public function send(Request $r, string $type, int $source, SignatureService $service, VehicleSalePdf $simi, InvoiceData $invoices, CommercialInvoicePdf $pdf)
    {
        $data = $r->validate(['request_uuid' => 'required|uuid', 'recipient_email' => 'required|email:rfc|max:255', 'recipient_name' => 'required|string|max:255', 'subject' => 'required|string|max:100']);
        abort_unless($r->user()->hasOperationalPermission($type === 'simi' ? ['accounts', 'sales executive', 'sales manager', 'salesperson'] : ['accounts', 'service manager', 'service advisor', 'parts advisor', 'parts manager']), 403);
        if ($type === 'simi') {
            $sale = Sale::forCurrentDealer()->with(['dealer', 'vehicle.extra', 'customer', 'salesperson', 'extra.tradeVehicle.extra', 'paymentPartner', 'financial', 'financialDocument', 'charges'])->findOrFail($source);
            Gate::authorize('printSimi', $sale);
            $content = $simi->simi($sale);
        } else {
            $record = $invoices->resolve('job_card', $source);
            $prepared = app(SignatureDocumentPdf::class)->appendSignaturePage($pdf->render([$invoices->data($record)]), $data['recipient_name']);
            $content = $prepared['content'];
            $data['signature_page'] = $prepared['page'];
        }
        $service->send($r->user()->dealer_id, $r->user()->id, $type, $source, $content, $data);

        return back()->with('status', 'Document sent for signature.');
    }

    private function envelope(Request $r, int $id): SignatureEnvelope
    {
        $envelope = SignatureEnvelope::where('dealer_id', $r->user()->dealer_id)->findOrFail($id);
        abort_unless(in_array($envelope->source_type, $this->sourceTypes($r), true), 403);

        return $envelope;
    }

    private function sourceTypes(Request $r): array
    {
        $types = [];
        if ($r->user()->hasOperationalPermission(['accounts', 'sales executive', 'sales manager', 'salesperson'])) {
            $types[] = 'simi';
        } if ($r->user()->hasOperationalPermission(['accounts', 'service manager', 'service advisor', 'parts advisor', 'parts manager'])) {
            $types[] = 'job_card';
        }

        return $types;
    }

    public function refresh(Request $r, int $envelope, SignatureService $service)
    {
        try {
            $service->refresh($this->envelope($r, $envelope));
        } catch (RequestException|ConnectionException) {
            return back()->withErrors(['docusign' => 'DocuSign could not refresh this envelope. Try again.']);
        }

        return back()->with('status', 'Signature status updated.');
    }

    public function download(Request $r, int $envelope, SignatureService $service)
    {
        try {
            $content = $service->download($this->envelope($r, $envelope));
        } catch (RequestException|ConnectionException) {
            abort(503, 'DocuSign could not download the signed document. Try again.');
        }

        return response($content, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="signed-document.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
