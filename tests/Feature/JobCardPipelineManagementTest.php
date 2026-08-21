<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardPipeline;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class JobCardPipelineManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_only_dealer_administrators_can_manage_job_card_pipelines(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $admin = $this->dealerUser($dealer, 'administrator');
        $pipeline = $this->pipeline($dealer, ['name' => 'Workshop']);
        $otherPipeline = $this->pipeline($otherDealer, ['name' => 'Other dealer']);
        JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'job_card_pipeline_id' => $pipeline->id,
            'status' => 'active',
        ]);
        JobCard::query()->create([
            'dealer_id' => $otherDealer->id,
            'job_card_pipeline_id' => $pipeline->id,
            'status' => 'active',
        ]);

        $this->actingAs($this->dealerUser($dealer, 'service manager'))
            ->get(route('app.job-card-pipelines.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('app.job-card-pipelines.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/JobCardPipelines/Index')
                ->where('job_card_pipelines.data.0.id', $pipeline->id)
                ->where('job_card_pipelines.data.0.job_cards', 1)
                ->where('job_card_pipelines.total', 1));

        $this->actingAs($admin)
            ->get(route('app.job-card-pipelines.edit', $otherPipeline))
            ->assertNotFound();
    }

    public function test_pipeline_creation_and_updates_keep_one_default_per_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $admin = $this->dealerUser($dealer, 'administrator');

        $this->actingAs($admin)
            ->post(route('app.job-card-pipelines.store'), [
                'name' => '  Preparation  ',
                'is_default' => false,
            ])
            ->assertSessionHasNoErrors();

        $preparation = JobCardPipeline::query()->sole();
        $this->assertSame('Preparation', $preparation->name);
        $this->assertTrue($preparation->is_default);
        $this->assertSame('active', $preparation->job_status);
        $this->assertSame($admin->id, $preparation->user_id);

        $this->actingAs($admin)
            ->post(route('app.job-card-pipelines.store'), [
                'name' => 'Ready for collection',
                'is_default' => true,
            ])
            ->assertSessionHasNoErrors();

        $ready = JobCardPipeline::query()->where('name', 'Ready for collection')->sole();
        $this->assertFalse($preparation->fresh()->is_default);
        $this->assertTrue($ready->is_default);

        $this->actingAs($admin)
            ->put(route('app.job-card-pipelines.update', $ready), [
                'name' => 'Ready for Collection',
                'is_default' => false,
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($ready->fresh()->is_default);

        $this->actingAs($admin)
            ->post(route('app.job-card-pipelines.store'), [
                'name' => 'Preparation',
                'is_default' => false,
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_archiving_the_default_promotes_another_pipeline_and_preserves_job_cards(): void
    {
        $dealer = Dealer::factory()->create();
        $admin = $this->dealerUser($dealer, 'administrator');
        $first = $this->pipeline($dealer, ['name' => 'Booked', 'is_default' => false]);
        $default = $this->pipeline($dealer, ['name' => 'In workshop', 'is_default' => true]);
        $jobCard = JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'job_card_pipeline_id' => $default->id,
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->patch(route('app.job-card-pipelines.archive', $default))
            ->assertRedirectToRoute('app.job-card-pipelines.index', ['status' => 'inactive']);

        $this->assertSame('inactive', $default->fresh()->status);
        $this->assertFalse($default->fresh()->is_default);
        $this->assertTrue($first->fresh()->is_default);
        $this->assertSame($default->id, $jobCard->fresh()->job_card_pipeline_id);

        $this->actingAs($admin)
            ->patch(route('app.job-card-pipelines.restore', $default))
            ->assertRedirectToRoute('app.job-card-pipelines.edit', $default);

        $this->assertSame('active', $default->fresh()->status);
        $this->assertFalse($default->fresh()->is_default);
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function pipeline(Dealer $dealer, array $overrides = []): JobCardPipeline
    {
        return JobCardPipeline::query()->create(array_replace([
            'dealer_id' => $dealer->id,
            'name' => 'Pipeline',
            'status' => 'active',
            'is_default' => false,
            'job_status' => 'active',
        ], $overrides));
    }
}
