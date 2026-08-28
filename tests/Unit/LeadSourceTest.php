<?php

namespace Tests\Unit;

use App\Leads\LeadSource;
use PHPUnit\Framework\TestCase;

class LeadSourceTest extends TestCase
{
    public function test_marketplace_email_sources_are_explicit(): void
    {
        self::assertSame('DoneDeal', LeadSource::DoneDeal->label());
        self::assertSame('Carzone', LeadSource::Carzone->label());
        self::assertSame('HappyDealer', LeadSource::HappyDealer->label());
    }
}
