<?php

namespace Tests\Unit;

use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardPipeline;
use App\Models\JobCardWorkCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class JobCardDomainRelationshipsTest extends TestCase
{
    public function test_job_card_has_separate_pipeline_and_work_category_relations(): void
    {
        $jobCard = new JobCard;

        self::assertBelongsTo(
            $jobCard->pipeline(),
            JobCardPipeline::class,
            'job_card_pipeline_id',
        );
        self::assertBelongsTo(
            $jobCard->workCategory(),
            JobCardWorkCategory::class,
            'job_card_work_category_id',
        );
    }

    public function test_job_card_pipeline_is_dealer_owned(): void
    {
        $pipeline = new JobCardPipeline;

        self::assertSame('job_card_pipelines', $pipeline->getTable());
        self::assertBelongsTo($pipeline->dealer(), Dealer::class, 'dealer_id');
        self::assertHasMany($pipeline->jobCards(), JobCard::class, 'job_card_pipeline_id');
    }

    public function test_job_card_work_category_is_global(): void
    {
        $category = new JobCardWorkCategory;

        self::assertSame('job_card_work_categories', $category->getTable());
        self::assertFalse(method_exists($category, 'dealer'));
        self::assertHasMany($category->jobCards(), JobCard::class, 'job_card_work_category_id');
    }

    public function test_dealer_does_not_expose_the_legacy_closed_pipeline_as_a_relation(): void
    {
        self::assertFalse(method_exists(new Dealer, 'closedPipeline'));
    }

    public function test_password_reset_required_is_cast_to_boolean(): void
    {
        $user = (new User)->forceFill(['password_reset_required' => 1]);

        self::assertTrue($user->password_reset_required);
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
