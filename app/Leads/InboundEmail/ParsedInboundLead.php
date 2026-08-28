<?php

namespace App\Leads\InboundEmail;

use App\Leads\LeadSource;

final readonly class ParsedInboundLead
{
    public function __construct(
        public LeadSource $source,
        public string $firstName,
        public string $lastName,
        public string $email,
        public string $phone,
        public string $registration,
        public string $make,
        public string $model,
        public string $message,
    ) {}

    public function isContactable(): bool
    {
        return $this->email !== '' || $this->phone !== '';
    }

    public function displayName(): string
    {
        return trim($this->firstName.' '.$this->lastName) ?: 'Unnamed lead';
    }
}
