<?php

namespace App\Leads\InboundEmail;

use Carbon\CarbonImmutable;

final readonly class InboundEmailMessage
{
    public function __construct(
        public string $messageId,
        public string $from,
        public string $replyTo,
        public string $subject,
        public string $textBody,
        public string $htmlBody,
        public ?CarbonImmutable $receivedAt = null,
    ) {}
}
