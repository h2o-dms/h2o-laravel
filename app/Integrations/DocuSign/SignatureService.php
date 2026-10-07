<?php

namespace App\Integrations\DocuSign;

use App\Models\DocuSignConnection;
use App\Models\SignatureEnvelope;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class SignatureService
{
    public function __construct(private DocuSignClient $client) {}

    public function send(int $dealerId, int $actorId, string $type, int $sourceId, string $pdf, array $data): SignatureEnvelope
    {
        return Cache::lock('signature-send-'.$dealerId, 90)->block(5, function () use ($dealerId, $actorId, $type, $sourceId, $pdf, $data) {
            $connection = DocuSignConnection::where('dealer_id', $dealerId)->first();
            if (! $connection) {
                throw ValidationException::withMessages(['recipient_email' => 'Connect DocuSign in Integrations first.']);
            }
            $existing = SignatureEnvelope::where('request_uuid', $data['request_uuid'])->first();
            if ($existing && ((int) $existing->dealer_id !== $dealerId || $existing->source_type !== $type || (int) $existing->source_id !== $sourceId || strtolower($existing->recipient_email) !== strtolower($data['recipient_email']))) {
                abort(409);
            }
            $fingerprint = hash('sha256', $connection->account_id.':'.$type.':'.$sourceId.':'.strtolower($data['recipient_email']));
            $envelope = SignatureEnvelope::firstOrCreate(['dealer_id' => $dealerId, 'fingerprint' => $fingerprint], ['source_type' => $type, 'source_id' => $sourceId, 'account_id' => $connection->account_id, 'request_uuid' => $data['request_uuid'], 'recipient_email' => $data['recipient_email'], 'recipient_name' => $data['recipient_name'], 'subject' => $data['subject'], 'document_content' => base64_encode($pdf), 'sent_by' => $actorId, 'status' => 'pending']);
            if ($envelope->envelope_id) {
                return $envelope;
            }
            if (! in_array($envelope->status, ['pending', 'rejected'], true)) {
                throw ValidationException::withMessages(['recipient_email' => 'The previous send needs a status refresh before it can be attempted again.']);
            }
            // Persist before the remote call. An interrupted request is never blindly resent.
            $envelope->update(['status' => 'sending']);
            try {
                $remote = $this->client->request($connection, 'POST', 'envelopes', ['transactionId' => $envelope->request_uuid, 'emailSubject' => $envelope->subject, 'documents' => [['documentBase64' => $envelope->document_content, 'name' => $type === 'simi' ? 'SIMI form.pdf' : 'Service invoice.pdf', 'fileExtension' => 'pdf', 'documentId' => '1']], 'recipients' => ['signers' => [['email' => $envelope->recipient_email, 'name' => $envelope->recipient_name, 'recipientId' => '1', 'routingOrder' => '1', 'tabs' => ['signHereTabs' => $this->tabs($type, $data['signature_page'] ?? 1)]]]], 'status' => 'sent'])->json();
                $envelope->update(['envelope_id' => $remote['envelopeId'], 'status' => $remote['status'] ?? 'sent', 'sent_at' => now()]);
            } catch (RequestException $e) {
                $code = strtoupper((string) $e->response->json('errorCode', ''));
                $duplicate = str_contains($code, 'DUPLICATE') || str_contains($code, 'EXISTS') || $e->response->status() === 409;
                if ($e->response->status() >= 400 && $e->response->status() < 500 && ! $duplicate) {
                    $envelope->update(['status' => 'rejected']);
                    throw ValidationException::withMessages(['recipient_email' => 'DocuSign rejected this request. Check the account connection and recipient details, then try again.']);
                }
                $envelope->update(['status' => 'uncertain']);
                throw ValidationException::withMessages(['recipient_email' => 'DocuSign did not confirm the send. Refresh its status to reconcile the request.']);
            } catch (\Throwable $e) {
                $envelope->update(['status' => 'uncertain']);
                throw ValidationException::withMessages(['recipient_email' => 'DocuSign did not confirm the send. Refresh its status to reconcile the request.']);
            }

            return $envelope;
        });
    }

    private function tabs(string $type, int $signaturePage): array
    {
        if ($type === 'simi') {
            return [['documentId' => '1', 'pageNumber' => '1', 'xPosition' => '150', 'yPosition' => '700', 'tabLabel' => 'Customer signature'], ['documentId' => '1', 'pageNumber' => '2', 'xPosition' => '150', 'yPosition' => '489', 'tabLabel' => 'Customer signature'], ['documentId' => '1', 'pageNumber' => '4', 'xPosition' => '150', 'yPosition' => '700', 'tabLabel' => 'Customer signature'], ['documentId' => '1', 'pageNumber' => '5', 'xPosition' => '150', 'yPosition' => '489', 'tabLabel' => 'Customer signature']];
        }

        return [['documentId' => '1', 'pageNumber' => (string) $signaturePage, 'xPosition' => '150', 'yPosition' => '250', 'tabLabel' => 'Customer signature']];
    }

    public function refresh(SignatureEnvelope $envelope): void
    {
        $connection = DocuSignConnection::where('dealer_id', $envelope->dealer_id)->where('account_id', $envelope->account_id)->first();
        if (! $connection) {
            throw ValidationException::withMessages(['docusign' => 'Reconnect the original DocuSign account to access this envelope.']);
        }
        if (! $envelope->envelope_id) {
            $matches = $this->client->request($connection, 'GET', 'envelopes', ['transaction_ids' => $envelope->request_uuid])->json('envelopes', []);
            $match = collect($matches)->first();
            if (! $match) {
                throw ValidationException::withMessages(['docusign' => 'DocuSign has not returned an envelope for this request. Check the account before retrying.']);
            }
            $envelope->update(['envelope_id' => $match['envelopeId']]);
        }
        $remote = $this->client->request($connection, 'GET', 'envelopes/'.rawurlencode($envelope->envelope_id))->json();
        $envelope->update(['status' => $remote['status'], 'completed_at' => ($remote['status'] ?? null) === 'completed' ? ($envelope->completed_at ?? now()) : null]);
    }

    public function download(SignatureEnvelope $envelope): string
    {
        $this->refresh($envelope);
        abort_unless($envelope->status === 'completed', 422, 'Only completed envelopes have a signed PDF.');
        $connection = DocuSignConnection::where('dealer_id', $envelope->dealer_id)->where('account_id', $envelope->account_id)->firstOrFail();

        return $this->client->request($connection, 'GET', 'envelopes/'.rawurlencode($envelope->envelope_id).'/documents/combined')->body();
    }
}
