<?php

namespace App\Leads\InboundEmail;

use Closure;

interface LeadMailboxClient
{
    public function test(ImapAccount $account): void;

    /** @param Closure(InboundEmailMessage): bool $handler */
    public function consume(ImapAccount $account, Closure $handler, int $limit = 100): int;
}
