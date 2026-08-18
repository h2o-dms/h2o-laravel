<?php

namespace Tests\Unit;

use App\Models\SaleExtra;
use PHPUnit\Framework\TestCase;

class SaleExtraDomainTest extends TestCase
{
    public function test_sale_costs_are_cast_from_legacy_json_to_an_array(): void
    {
        $saleExtra = new SaleExtra;
        $saleExtra->setRawAttributes([
            'sale_costs' => '{"labour":125.5,"parts":40}',
        ]);

        self::assertSame([
            'labour' => 125.5,
            'parts' => 40,
        ], $saleExtra->sale_costs);
        self::assertSame('array', $saleExtra->getCasts()['sale_costs']);
    }
}
