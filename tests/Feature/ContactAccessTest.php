<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class ContactAccessTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
        $this->createTestSchedules();
    }

    public function test_contact_index_only_contains_the_current_dealers_records(): void
    {
        $dealer = Dealer::factory()->create(['name' => 'Dublin Motors']);
        $otherDealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['permissions' => 'accounts']);
        $visibleContact = Contact::factory()->forDealer($dealer)->create();
        Contact::factory()->forDealer($otherDealer)->create();

        $this->actingAs($user)
            ->get(route('app.contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Contacts/Index')
                ->where('dealer.id', $dealer->id)
                ->where('dealer.name', 'Dublin Motors')
                ->has('contacts.data', 1)
                ->where('contacts.data.0.id', $visibleContact->id));
    }

    public function test_contact_index_search_and_role_filter_stay_dealer_scoped(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['permissions' => 'sales executive']);
        Contact::factory()->forDealer($dealer)->create([
            'first_name' => 'Aisling',
            'last_name' => 'Murphy',
            'type' => 'customer',
        ]);
        Contact::factory()->forDealer($dealer)->create([
            'first_name' => 'Parts',
            'last_name' => 'Supplier',
            'type' => 'supplier',
        ]);

        $this->actingAs($user)
            ->get(route('app.contacts.index', ['search' => 'Aisling', 'type' => 'customer']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('contacts.data', 1)
                ->where('contacts.data.0.display_name', 'Aisling Murphy'));
    }

    public function test_contact_detail_cannot_resolve_a_record_from_another_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['permissions' => 'service advisor']);
        $otherContact = Contact::factory()->forDealer($otherDealer)->create();

        $this->actingAs($user)
            ->get(route('app.contacts.show', $otherContact))
            ->assertNotFound();
    }

    public function test_contact_detail_exposes_existing_activity_counts(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['permissions' => 'service manager']);
        $contact = Contact::factory()->forDealer($dealer)->create();
        $contact->leads()->create(['dealer_id' => $dealer->id]);
        $contact->leads()->create(['dealer_id' => $dealer->id]);

        $this->actingAs($user)
            ->get(route('app.contacts.show', $contact))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Contacts/Show')
                ->where('contact.id', $contact->id)
                ->where('contact.counts.leads', 2));
    }

    public function test_unlisted_access_level_cannot_open_contacts(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create([
            'permissions' => 'technician',
            'type' => 'technician',
        ]);

        $this->actingAs($user)
            ->get(route('app.contacts.index'))
            ->assertForbidden();
    }
}
