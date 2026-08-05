<?php

namespace App\Tenancy;

use App\Models\Dealer;
use LogicException;

class DealerContext
{
    private ?Dealer $dealer = null;

    public function set(Dealer $dealer): void
    {
        $this->dealer = $dealer;
    }

    public function clear(): void
    {
        $this->dealer = null;
    }

    public function hasDealer(): bool
    {
        return $this->dealer !== null;
    }

    public function dealer(): Dealer
    {
        return $this->dealer
            ?? throw new LogicException('No dealer has been resolved for the current context.');
    }

    public function id(): int
    {
        return (int) $this->dealer()->getKey();
    }
}
