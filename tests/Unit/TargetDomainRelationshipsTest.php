<?php

namespace Tests\Unit;

use App\Models\Dealer;
use App\Models\Target;
use App\Models\TargetField;
use App\Models\User;
use App\Policies\TargetPolicy;
use App\Support\LegacyForeignKeyRules;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class TargetDomainRelationshipsTest extends TestCase
{
    public function test_target_has_expected_casts_and_relations(): void
    {
        $target = new Target;

        self::assertSame('targets', $target->getTable());
        self::assertSame('integer', $target->getCasts()['year']);
        self::assertSame('integer', $target->getCasts()['month']);
        self::assertSame('integer', $target->getCasts()['user_id']);
        self::assertSame('integer', $target->getCasts()['split_id']);
        self::assertSame('decimal:2', $target->getCasts()['value']);
        self::assertContains('user_dimension_key', $target->getGuarded());

        self::assertBelongsTo($target->dealer(), Dealer::class, 'dealer_id');
        self::assertBelongsTo($target->field(), TargetField::class, 'field_id');
        self::assertBelongsTo($target->user(), User::class, 'user_id');
    }

    public function test_target_owners_expose_reverse_relations(): void
    {
        self::assertHasMany((new Dealer)->targets(), Target::class, 'dealer_id');
        self::assertHasMany((new TargetField)->targets(), Target::class, 'field_id');
        self::assertHasMany((new User)->targets(), Target::class, 'user_id');
    }

    public function test_only_active_dealer_administrators_can_manage_targets(): void
    {
        $policy = new TargetPolicy;
        $target = new Target(['dealer_id' => 6]);
        $administrator = $this->makeUser('administrator', 6);
        $salesManager = $this->makeUser('sales manager', 6);
        $otherDealerAdministrator = $this->makeUser('administrator', 8);

        self::assertTrue($policy->viewAny($administrator));
        self::assertTrue($policy->view($administrator, $target));
        self::assertTrue($policy->update($administrator, $target));
        self::assertFalse($policy->viewAny($salesManager));
        self::assertFalse($policy->view($otherDealerAdministrator, $target));
    }

    public function test_target_foreign_key_rules_preserve_polymorphic_split_and_user_restriction(): void
    {
        self::assertContains('targets.split_id', LegacyForeignKeyRules::ignoredForeignKeys());
        self::assertTrue(LegacyForeignKeyRules::shouldRestrictOnUpdate('targets', 'user_id'));
        self::assertFalse(LegacyForeignKeyRules::shouldRestrictOnUpdate('targets', 'dealer_id'));
    }

    private function makeUser(string $accessLevel, int $dealerId): User
    {
        return (new User)->forceFill([
            'dealer_id' => $dealerId,
            'status' => 'active',
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ])->setRelation('dealer', new Dealer(['id' => $dealerId, 'status' => 'active']));
    }

    private static function assertBelongsTo(
        BelongsTo $relation,
        string $relatedClass,
        string $foreignKey,
    ): void {
        self::assertSame($relatedClass, $relation->getRelated()::class);
        self::assertSame($foreignKey, $relation->getForeignKeyName());
    }

    private static function assertHasMany(
        HasMany $relation,
        string $relatedClass,
        string $foreignKey,
    ): void {
        self::assertSame($relatedClass, $relation->getRelated()::class);
        self::assertSame($foreignKey, $relation->getForeignKeyName());
    }
}
