<?php

namespace Tests\Unit;

use App\Leads\InboundEmail\ImapAccount;
use App\Leads\InboundEmail\InboundEmailMessage;
use App\Leads\InboundEmail\WebklexLeadMailboxClient;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\IMAP;
use Webklex\PHPIMAP\Message;
use Webklex\PHPIMAP\Query\WhereQuery;

class WebklexLeadMailboxClientTest extends TestCase
{
    public function test_bodies_are_read_one_at_a_time_and_seen_flags_do_not_skip_uids(): void
    {
        [$mailbox, $query, $account] = $this->mailbox([101, 105, 109]);
        $events = [];
        foreach ([101, 105] as $uid) {
            $message = $this->message($query, $uid);
            $message->shouldReceive('parseBody')->once()->andReturnUsing(function () use ($message, $uid, &$events) {
                $events[] = 'read:'.$uid;

                return $message;
            });
            $message->shouldReceive('setFlag')->once()->with('Seen');
        }
        $query->shouldNotReceive('getMessageByUid')->with(109);
        $count = $mailbox->consume($account, function (InboundEmailMessage $message) use (&$events): bool {
            $events[] = 'handled:'.$message->messageId;

            return true;
        }, 2);
        self::assertSame(2, $count);
        self::assertSame(['read:101', 'handled:101', 'read:105', 'handled:105'], $events);
    }

    public function test_oversized_and_unhandled_messages_remain_unread_and_later_mail_is_processed(): void
    {
        [$mailbox, $query, $account] = $this->mailbox([101, 105]);
        $large = $this->message($query, 101, WebklexLeadMailboxClient::MAX_MESSAGE_BYTES + 1);
        $large->shouldNotReceive('parseBody');
        $large->shouldNotReceive('setFlag');
        $normal = $this->message($query, 105);
        $normal->shouldReceive('parseBody')->once()->andReturnSelf();
        $normal->shouldNotReceive('setFlag');
        Log::shouldReceive('warning')->once()->with(Mockery::type('string'), [
            'dealer_id' => 11, 'uid' => 101, 'bytes' => WebklexLeadMailboxClient::MAX_MESSAGE_BYTES + 1,
        ]);
        $handled = [];
        $count = $mailbox->consume($account, function (InboundEmailMessage $message) use (&$handled): bool {
            $handled[] = $message->messageId;

            return false;
        });
        self::assertSame(0, $count);
        self::assertSame(['105'], $handled);
    }

    public function test_handler_failure_disconnects_the_mailbox_without_marking_the_message_seen(): void
    {
        [$mailbox, $query, $account] = $this->mailbox([101]);
        $message = $this->message($query, 101);
        $message->shouldReceive('parseBody')->once()->andReturnSelf();
        $message->shouldNotReceive('setFlag');
        $this->expectExceptionMessage('Import failed');
        $mailbox->consume($account, fn () => throw new RuntimeException('Import failed'));
    }

    private function mailbox(array $uids): array
    {
        $query = Mockery::mock(WhereQuery::class);
        $query->shouldReceive('whereUnseen')->once()->andReturnSelf();
        $query->shouldReceive('setSequence')->once()->with(IMAP::ST_UID)->andReturnSelf();
        $query->shouldReceive('fetchOptions')->once()->with(IMAP::FT_PEEK)->andReturnSelf();
        $query->shouldReceive('fetchBody')->once()->with(false)->andReturnSelf();
        $query->shouldReceive('search')->once()->andReturn(collect($uids));
        $folder = Mockery::mock(Folder::class);
        $folder->shouldReceive('query')->once()->andReturn($query);
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('connect')->once();
        $client->shouldReceive('disconnect')->once();
        $client->shouldReceive('getFolder')->once()->with('INBOX')->andReturn($folder);
        $clients = Mockery::mock(ClientManager::class);
        $clients->shouldReceive('make')->once()->andReturn($client);

        return [new WebklexLeadMailboxClient($clients), $query, new ImapAccount(11, 'imap.example.ie', 993, 'INBOX', 'leads', 'secret')];
    }

    private function message(WhereQuery $query, int $uid, int $size = 1024): Message
    {
        $message = Mockery::mock(Message::class);
        $query->shouldReceive('getMessageByUid')->once()->with($uid)->andReturn($message);
        $message->shouldReceive('getSize')->once()->andReturn($size);
        $message->shouldReceive('getMessageId')->andReturn((string) $uid);
        $message->shouldReceive('getFrom', 'getReplyTo', 'getDate')->andReturn(null);
        $message->shouldReceive('getSubject')->andReturn('Vehicle enquiry');
        $message->shouldReceive('getTextBody')->andReturn('Enquiry');
        $message->shouldReceive('getHTMLBody')->andReturn('');

        return $message;
    }
}
