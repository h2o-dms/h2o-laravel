<?php

namespace Tests\Unit;

use App\Models\Dealer;
use App\Tenancy\DealerContext;
use LogicException;
use PHPUnit\Framework\TestCase;

class DealerContextTest extends TestCase
{
    public function test_it_exposes_and_clears_the_current_dealer(): void
    {
        $dealer = new Dealer;
        $dealer->setAttribute('id', 8);

        $context = new DealerContext;
        $context->set($dealer);

        self::assertTrue($context->hasDealer());
        self::assertSame(8, $context->id());
        self::assertSame($dealer, $context->dealer());

        $context->clear();

        self::assertFalse($context->hasDealer());
    }

    public function test_it_rejects_access_without_a_resolved_dealer(): void
    {
        $this->expectException(LogicException::class);

        (new DealerContext)->dealer();
    }
}
