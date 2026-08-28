<?php

namespace Tests\Unit;

use App\Sales\LegacySaleChargeParser;
use PHPUnit\Framework\TestCase;

class LegacySaleChargeParserTest extends TestCase
{
    public function test_it_parses_current_legacy_charge_rows(): void
    {
        $charges = (new LegacySaleChargeParser)->parse(json_encode([
            ['name' => 'Delivery', 'amount' => 100, 'vatRate' => 23],
            ['name' => 'Paint protection', 'amount' => '50.25', 'vatRate' => 13.5],
        ]));

        self::assertSame([
            ['description' => 'Delivery', 'amount' => 100.0, 'vat_rate' => 23.0],
            ['description' => 'Paint protection', 'amount' => 50.25, 'vat_rate' => 13.5],
        ], $charges);
    }

    public function test_it_preserves_older_named_amount_maps(): void
    {
        self::assertSame([
            ['description' => 'labour', 'amount' => 125.5, 'vat_rate' => 0.0],
            ['description' => 'parts', 'amount' => 40.0, 'vat_rate' => 0.0],
        ], (new LegacySaleChargeParser)->parse('{"labour":125.5,"parts":40}'));
    }
}
