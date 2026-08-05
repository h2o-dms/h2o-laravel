<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\Dealer;
use PHPUnit\Framework\TestCase;

class BelongsToDealerTest extends TestCase
{
    public function test_it_compares_a_models_dealer_without_loose_matching(): void
    {
        $contact = new Contact;
        $contact->setAttribute('dealer_id', 6);

        $sameDealer = new Dealer;
        $sameDealer->setAttribute('id', 6);

        self::assertTrue($contact->belongsToDealer($sameDealer));
        self::assertTrue($contact->belongsToDealer(6));
        self::assertFalse($contact->belongsToDealer(8));
    }
}
