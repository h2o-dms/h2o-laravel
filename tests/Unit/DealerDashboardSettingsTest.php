<?php

namespace Tests\Unit;

use App\Models\Dealer;
use Tests\TestCase;

class DealerDashboardSettingsTest extends TestCase
{
    public function test_dashboard_settings_are_cast_to_an_array(): void
    {
        $dealer = (new Dealer)->setRawAttributes([
            'dashboard_settings' => '{"dashboard":"classic","widgets":["stock","sales"]}',
        ]);

        self::assertSame('array', $dealer->getCasts()['dashboard_settings']);
        self::assertSame([
            'dashboard' => 'classic',
            'widgets' => ['stock', 'sales'],
        ], $dealer->dashboard_settings);
    }
}
