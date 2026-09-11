<?php

namespace Tests\Unit;

use App\Console\Commands\ImportLegacyDatabase;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class LegacyQuoteDeliveryTimestampMappingTest extends TestCase
{
    public function test_legacy_quote_delivery_timestamps_have_explicit_import_targets(): void
    {
        $property = new ReflectionProperty(ImportLegacyDatabase::class, 'legacyColumnOverrides');
        $mappings = $property->getValue(new ImportLegacyDatabase);

        self::assertSame('printed_at', $mappings['sys_dealer_quotes.quotePrintedAt'] ?? null);
        self::assertSame('sent_at', $mappings['sys_dealer_quotes.quoteEmailedAt'] ?? null);
    }
}
