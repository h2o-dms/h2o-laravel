<?php

namespace Tests\Unit;

use App\Models\VatType;
use Tests\TestCase;

class VatTypeTest extends TestCase
{
    public function test_include_in_tax_report_is_cast_to_boolean(): void
    {
        $vatType = (new VatType)->forceFill([
            'include_in_tax_report' => 1,
        ]);

        self::assertTrue($vatType->include_in_tax_report);
    }
}
