<?php

namespace Tests\Unit;

use App\Models\Dealer;
use App\Models\Lead;
use App\Models\LeadEmail;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\LegacyForeignKeyRules;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class LeadEmailDomainRelationshipsTest extends TestCase
{
    public function test_lead_email_has_expected_casts_and_relations(): void
    {
        $email = new LeadEmail;

        self::assertSame('lead_emails', $email->getTable());
        self::assertSame('integer', $email->getCasts()['dealer_id']);
        self::assertSame('integer', $email->getCasts()['lead_id']);
        self::assertSame('datetime', $email->getCasts()['received_at']);
        self::assertBelongsTo($email->dealer(), Dealer::class, 'dealer_id');
        self::assertBelongsTo($email->lead(), Lead::class, 'lead_id');
    }

    public function test_owners_expose_lead_email_and_vehicle_assignment_relations(): void
    {
        self::assertHasMany((new Dealer)->leadEmails(), LeadEmail::class, 'dealer_id');
        self::assertHasMany((new Lead)->leadEmails(), LeadEmail::class, 'lead_id');
        self::assertHasMany((new User)->assignedVehicles(), Vehicle::class, 'salesperson_id');
        self::assertBelongsTo((new Vehicle)->salesperson(), User::class, 'salesperson_id');
    }

    public function test_import_rules_define_cleanup_for_new_foreign_keys(): void
    {
        self::assertSame('dealers', LegacyForeignKeyRules::belongsToOverrides()['lead_emails.dealer_id']);
        self::assertSame('leads', LegacyForeignKeyRules::belongsToOverrides()['lead_emails.lead_id']);
        self::assertSame('users', LegacyForeignKeyRules::belongsToOverrides()['vehicles.salesperson_id']);
        self::assertSame('delete_orphan_rows', LegacyForeignKeyRules::orphanCleanupStrategy('lead_emails', 'dealer_id'));
        self::assertSame('nullify_invalid_references', LegacyForeignKeyRules::orphanCleanupStrategy('lead_emails', 'lead_id'));
        self::assertSame('nullify_invalid_references', LegacyForeignKeyRules::orphanCleanupStrategy('vehicles', 'salesperson_id'));
    }

    private static function assertBelongsTo(BelongsTo $relation, string $relatedClass, string $foreignKey): void
    {
        self::assertSame($relatedClass, $relation->getRelated()::class);
        self::assertSame($foreignKey, $relation->getForeignKeyName());
    }

    private static function assertHasMany(HasMany $relation, string $relatedClass, string $foreignKey): void
    {
        self::assertSame($relatedClass, $relation->getRelated()::class);
        self::assertSame($foreignKey, $relation->getForeignKeyName());
    }
}
