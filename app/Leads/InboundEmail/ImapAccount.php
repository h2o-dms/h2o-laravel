<?php

namespace App\Leads\InboundEmail;

final readonly class ImapAccount
{
    public function __construct(
        public int $dealerId,
        public string $host,
        public int $port,
        public string $mailbox,
        public string $username,
        public string $password,
    ) {}
}
