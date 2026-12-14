<?php

namespace App\Integrations;

use App\Models\JobCard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class Sendmode
{
    public function __construct(private DealerIntegrationSettings $settings) {}

    public function senders(int $dealer): array
    {
        return Schema::hasTable('sms_senders') ? DB::table('sms_senders')->where('dealer_id', $dealer)->where('status', 'active')
            ->orderBy('label')->get(['label', 'value'])->map(fn ($row) => (array) $row)->all() : [];
    }

    public static function mobile(?string $value): ?string
    {
        $number = preg_replace('/[^0-9+]/', '', (string) $value);
        $number = preg_replace('/^(?:\+353|00353|353)(?=8\d{8}$)/', '0', $number);

        return preg_match('/^08\d{8}$/D', $number) ? $number : null;
    }

    public static function jobMobile(JobCard $job): ?string
    {
        $contact = $job->contact;
        if ($contact && (int) $contact->dealer_id === (int) $job->dealer_id) {
            return self::mobile($contact->mobile);
        }

        return $job->contact_id ? null : self::mobile($job->contact_phone);
    }

    public function balance(int $dealer): float
    {
        $response = $this->request($dealer, 'credits');
        if (! is_numeric($response['balance'] ?? null)) {
            throw new RuntimeException('Sendmode did not return a credit balance.');
        }

        return (float) $response['balance'];
    }

    public function send(int $dealer, string $sender, ?string $number, string $content, string $reference): void
    {
        $mobile = self::mobile($number);
        $message = trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/p>/i', "\n", $content)), ENT_QUOTES, 'UTF-8'));
        if (! $mobile || $message === '' || mb_strlen($message) > 459) {
            throw new RuntimeException('SMS requires an Irish mobile number and a message of 1–459 characters.');
        }
        if (! in_array($sender, array_column($this->senders($dealer), 'value'), true)) {
            throw new RuntimeException('The Sendmode sender is no longer active for this dealer.');
        }
        if ($this->balance($dealer) < 1) {
            throw new RuntimeException('The Sendmode account has no remaining credits.');
        }

        $this->request($dealer, 'send', ['message' => json_encode([
            'messagetext' => $message, 'senderid' => $sender, 'recipients' => [$mobile], 'customerid' => $reference,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }

    private function request(int $dealer, string $endpoint, ?array $payload = null): array
    {
        $key = $this->settings->sendmodeKey($dealer);
        if (! $key) {
            throw new RuntimeException('No Sendmode API key is configured for this dealer.');
        }
        $http = Http::acceptJson()->withHeaders(['Authorization' => $key])->withoutRedirecting()
            ->connectTimeout(5)->timeout(20)->baseUrl('https://rest.sendmode.com/v2');

        try {
            $response = $payload === null ? $http->get($endpoint, ['access_key' => $key]) : $http->asForm()->post($endpoint, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException($payload === null ? 'Sendmode is currently unreachable.' : 'Sendmode did not confirm delivery. Check its history before sending again.');
        }

        if (! $response->successful() || (int) $response->json('statusCode', -1) !== 0) {
            throw new RuntimeException('Sendmode rejected the request. Check the API key, credit balance and sender.');
        }

        return $response->json();
    }
}
