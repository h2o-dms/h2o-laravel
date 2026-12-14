<?php

namespace Tests\Feature;

use App\Models\Contact;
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
        (require database_path('migrations/2026_12_14_090000_extend_health_check_quote_items.php'))->up();
    }

    public function test_follow_up_quote_prefills_diagnosis_and_linked_service_cost_with_vat(): void
    {
        $dealer = Dealer::factory()->create(['health_check_enabled' => true]);
        $manager = User::factory()->forDealer($dealer)->create(['permissions' => 'administrator', 'type' => 'administrator']);
        $contact = Contact::factory()->forDealer($dealer)->create(['type' => 'customer']);
        $vat = DB::table('vat_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Service VAT', 'type' => 'sales', 'rate' => 23]);
        $cost = DB::table('costs')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Labour', 'category' => 'Service Aftersales',
            'category_key' => 'service_aftersales', 'description' => '', 'default_amount' => 80, 'vat_rate' => 0]);
        $item = ['title' => 'Front brakes', 'display_order' => 0, 'status' => 'active', 'quote_info' => 'Replace front pads', 'cost_id' => $cost, 'cost_quantity' => '1.50'];
        $this->actingAs($manager)->post(route('app.health-check-items.store'), $item)->assertSessionHasErrors('cost_id');
        DB::table('costs')->where('id', $cost)->update(['sales_vat_type_id' => $vat]);
        $this->post(route('app.health-check-items.store'), $item)->assertSessionHasNoErrors();

        $job = DB::table('job_cards')->insertGetId(['dealer_id' => $dealer->id, 'number' => 10, 'contact_id' => $contact->id, 'contact_name' => 'Test Customer']);
        $check = DB::table('health_checks')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Safety', 'items' => json_encode([1])]);
        $this->post(route('app.job-cards.health-check.store', $job), ['health_check_id' => $check])->assertSessionHasNoErrors();
        $check = DB::table('job_cards_health')->where('job_card_id', $job)->first();
        $this->put(route('app.job-cards.health-check.update', $job), [
            'id' => $check->id, 'revision' => hash('sha256', $check->items), 'complete' => true,
            'items' => [['itemId' => 1, 'severity' => 'red']],
        ])->assertSessionHasNoErrors();
        $this->get(route('app.quotes.create', ['health_check_job' => $job]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('initial_lines', 2)
                ->where('initial_lines.0.description', 'Replace front pads')->where('initial_lines.0.health_severity', 'red')
                ->where('initial_lines.1.item_id', $cost)->where('initial_lines.1.quantity', '1.50')
                ->where('initial_lines.1.vat_type_id', $vat));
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
        DB::table('job_cards_health')->where('job_card_id', 1)->update(['items' => '[]']);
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
