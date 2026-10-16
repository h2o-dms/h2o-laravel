<?php

namespace App\Leads\InboundEmail;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\IMAP;

final class WebklexLeadMailboxClient implements LeadMailboxClient
{
    public const MAX_MESSAGE_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly ClientManager $clients) {}

    public function test(ImapAccount $account): void
    {
        $client = $this->connect($account);

        try {
            if (! $client->getFolder($account->mailbox)) {
                throw new RuntimeException('The configured IMAP mailbox does not exist.');
            }
        } finally {
            $client->disconnect();
        }
    }

    public function consume(ImapAccount $account, Closure $handler, int $limit = 100): int
    {
        $client = $this->connect($account);
        $processed = 0;

        try {
            $folder = $client->getFolder($account->mailbox);
            if (! $folder) {
                throw new RuntimeException('The configured IMAP mailbox does not exist.');
            }

            $query = $folder->query()->whereUnseen()->setSequence(IMAP::ST_UID)->fetchOptions(IMAP::FT_PEEK)->fetchBody(false);
            // Keep stable UIDs while successful imports remove messages from the unread search.
            $uids = $query->search()->take(max(1, $limit));
            foreach ($uids as $uid) {
                $message = $query->getMessageByUid($uid);
                $size = $message->getSize();
                if ($size > self::MAX_MESSAGE_BYTES) {
                    Log::warning('Lead email exceeds the import size limit and remains unread.', [
                        'dealer_id' => $account->dealerId, 'uid' => $uid, 'bytes' => $size,
                    ]);

                    continue;
                }
                $message->parseBody();
                $messageId = trim((string) $message->getMessageId());
                if ($messageId === '') {
                    $messageId = hash('sha256', implode('|', [
                        $account->username,
                        $account->mailbox,
                        (string) $message->getUid(),
                        (string) $message->getSubject(),
                    ]));
                }

                $date = null;
                try {
                    $dateValue = $message->getDate()?->first();
                    $date = $dateValue ? CarbonImmutable::parse((string) $dateValue)->utc() : null;
                } catch (Throwable) {
                    // Some providers send malformed Date headers; database receipt time is the fallback.
                }

                $handled = $handler(new InboundEmailMessage(
                    messageId: $messageId,
                    from: $this->address($message->getFrom()),
                    replyTo: $this->address($message->getReplyTo()),
                    subject: trim((string) $message->getSubject()),
                    textBody: trim((string) $message->getTextBody()),
                    htmlBody: (string) $message->getHTMLBody(),
                    receivedAt: $date,
                ));

                if ($handled) {
                    $message->setFlag('Seen');
                    $processed++;
                }
            }
        } finally {
            $client->disconnect();
        }

        return $processed;
    }

    private function connect(ImapAccount $account): Client
    {
        $client = $this->clients->make([
            'host' => $account->host,
            'port' => $account->port,
            'protocol' => 'imap',
            'encryption' => 'ssl',
            'validate_cert' => true,
            'username' => $account->username,
            'password' => $account->password,
            'timeout' => 30,
        ]);
        $client->connect();

        return $client;
    }

    private function address(mixed $attribute): string
    {
        if (! $attribute || ! $attribute->first()) {
            return '';
        }

        $address = (array) $attribute->toArray()[0];

        return trim(($address['mailbox'] ?? '').'@'.($address['host'] ?? ''), '@');
    }
}
