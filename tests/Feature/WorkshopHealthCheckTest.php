<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class WorkshopHealthCheckTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->id();
            $table->integer('technician_id')->nullable();
        });
        (require database_path('migrations/2026_12_02_090000_create_workshop_health_checks.php'))->up();
    }

    public function test_a_dealer_assigns_saves_and_completes_an_inspection_without_using_another_dealers_items(): void
    {
        $dealer = Dealer::factory()->create(['health_check_enabled' => true]);
        $other = Dealer::factory()->create(['health_check_enabled' => true]);
        $manager = User::factory()->create(['dealer_id' => $dealer->id, 'permissions' => 'service manager', 'type' => 'service manager']);
        DB::table('job_cards')->insert([
            ['id' => 1, 'dealer_id' => $dealer->id, 'number' => 100, 'registration' => '231SO56'],
            ['id' => 2, 'dealer_id' => $other->id, 'number' => 200, 'registration' => '232SO1'],
        ]);
        DB::table('health_items')->insert([
            ['id' => 1, 'title' => 'Front brakes', 'dealer_id' => 0],
            ['id' => 2, 'title' => 'Private item', 'dealer_id' => $other->id],
        ]);

        $this->actingAs($manager)->post(route('app.health-checks.store'), [
            'name' => 'Safety inspection', 'items' => [2], 'status' => 'active',
        ])->assertSessionHasErrors('items.0');
        $this->post(route('app.health-checks.store'), [
            'name' => 'Safety inspection', 'items' => [1], 'status' => 'active',
        ])->assertSessionHasNoErrors();

        $this->post(route('app.job-cards.health-check.store', 2), ['health_check_id' => 1])->assertNotFound();
        $this->post(route('app.job-cards.health-check.store', 1), ['health_check_id' => 1])->assertSessionHasNoErrors();
        $check = DB::table('job_cards_health')->where('job_card_id', 1)->first();
        $this->get(route('app.job-cards.health-check.show', 1))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/WorkshopHealthChecks/Show')
                ->where('check.items.0.title', 'Front brakes')
                ->where('can_edit', true));

        $payload = ['id' => $check->id, 'revision' => hash('sha256', $check->items),
            'items' => [['itemId' => 1, 'severity' => 'red', 'note' => 'Replace pads']], 'complete' => true];
        $this->put(route('app.job-cards.health-check.update', 1), $payload)->assertSessionHasNoErrors();
        $check = DB::table('job_cards_health')->where('job_card_id', 1)->first();
        $this->assertNotNull($check->completed_at);
        $this->assertSame('red', json_decode($check->items, true)[0]['severity']);
        $this->put(route('app.job-cards.health-check.update', 1), $payload)->assertSessionHasErrors('items');
        $this->get(route('app.job-cards.health-check.pdf', 1))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
