<?php

namespace Tests\Unit;

use App\Console\Commands\ImportLegacyDatabase;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class LegacyContactAlternateEmailMappingTest extends TestCase
{
    public function test_legacy_contact_alternate_email_has_an_explicit_import_target(): void
    {
        $property = new ReflectionProperty(ImportLegacyDatabase::class, 'legacyColumnOverrides');
        $mappings = $property->getValue(new ImportLegacyDatabase);

        self::assertSame('alt_email', $mappings['sys_dealer_contacts.contactAltEmail'] ?? null);
    }
}
