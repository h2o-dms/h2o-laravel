<?php

namespace Tests\Feature;

use App\Contacts\ActiveContactEmail;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class ContactManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_authorized_user_can_open_and_create_a_person_contact(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');

        $this->actingAs($user)
            ->get(route('app.contacts.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Contacts/Form')
                ->where('mode', 'create')
                ->where('contact', null));

        $response = $this->actingAs($user)->post(route('app.contacts.store'), $this->payload([
            'type' => 'both',
            'email' => '  PERSON@EXAMPLE.IE ',
            'alt_email' => '  PERSON.ALT@EXAMPLE.IE ',
        ]));

        $contact = Contact::query()->sole();

        $response->assertRedirectToRoute('app.contacts.show', $contact);
        $this->assertSame('person@example.ie', $contact->email);
        $this->assertSame('person.alt@example.ie', $contact->alt_email);
        $this->assertSame('person', $contact->kind);
        $this->assertSame('both', $contact->type);
        $this->assertSame($dealer->id, $contact->dealer_id);
        $this->assertSame('yes', $contact->gdpr['email']);
    }

    public function test_inline_creation_returns_a_selectable_customer_and_validation_errors_as_json(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'service advisor');
        $this->actingAs($actor)->postJson(route('app.contacts.store'), $this->payload([
            'dealer_id' => Dealer::factory()->create()->id,
        ]))->assertCreated()->assertJsonPath('contact.name', 'Aoife Murphy')
            ->assertJsonPath('contact.email', 'aoife@example.ie')->assertJsonPath('contact.phone', '087 555 0101');
        $this->assertSame($dealer->id, Contact::query()->sole()->dealer_id);
        $this->postJson(route('app.contacts.store'), $this->payload())->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(route('app.contacts.store'), $this->payload(['first_name' => '', 'email' => 'new@example.ie']))
            ->assertUnprocessable()->assertJsonValidationErrors('first_name');
        $this->assertDatabaseCount('contacts', 1);
        $this->actingAs($this->dealerUser($dealer, 'technician'))->postJson(route('app.contacts.store'), $this->payload())
            ->assertForbidden();
    }

    public function test_company_contact_uses_company_name_and_optional_contact_person(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');

        $this->actingAs($user)->post(route('app.contacts.store'), $this->payload([
            'kind' => 'company',
            'type' => 'supplier',
            'company_name' => 'Northwest Parts Ltd',
            'first_name' => '',
            'last_name' => '',
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('contacts', [
            'dealer_id' => $dealer->id,
            'kind' => 'company',
            'type' => 'supplier',
            'name' => 'Northwest Parts Ltd',
            'first_name' => '',
            'last_name' => '',
        ]);
    }

    public function test_active_duplicate_email_is_blocked_inside_the_same_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service advisor');
        Contact::factory()->forDealer($dealer)->create(['email' => 'customer@example.ie']);

        $this->actingAs($user)
            ->from(route('app.contacts.create'))
            ->post(route('app.contacts.store'), $this->payload([
                'email' => ' CUSTOMER@EXAMPLE.IE ',
            ]))
            ->assertRedirect(route('app.contacts.create'))
            ->assertSessionHasErrors([
                'email' => ActiveContactEmail::MESSAGE,
            ]);

        $this->assertDatabaseCount('contacts', 1);
    }

    public function test_email_can_match_archived_contact_or_active_contact_in_another_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');

        Contact::factory()->forDealer($dealer)->create([
            'email' => 'shared@example.ie',
            'status' => 'archived',
        ]);
        Contact::factory()->forDealer($otherDealer)->create([
            'email' => 'shared@example.ie',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->post(route('app.contacts.store'), $this->payload([
                'email' => 'shared@example.ie',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Contact::query()->forDealer($dealer)->count());
    }

    public function test_primary_and_alternate_email_are_unique_across_active_contacts(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        Contact::factory()->forDealer($dealer)->create([
            'email' => 'primary@example.ie',
            'alt_email' => 'alternate@example.ie',
        ]);

        $this->actingAs($user)
            ->post(route('app.contacts.store'), $this->payload([
                'email' => 'ALTERNATE@EXAMPLE.IE',
            ]))
            ->assertSessionHasErrors(['email' => ActiveContactEmail::MESSAGE]);

        $this->actingAs($user)
            ->post(route('app.contacts.store'), $this->payload([
                'email' => 'new@example.ie',
                'alt_email' => 'PRIMARY@EXAMPLE.IE',
            ]))
            ->assertSessionHasErrors(['alt_email' => ActiveContactEmail::MESSAGE]);

        $this->assertDatabaseCount('contacts', 1);
    }

    public function test_primary_and_alternate_email_must_differ_on_the_same_contact(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');

        $this->actingAs($user)
            ->post(route('app.contacts.store'), $this->payload([
                'email' => 'same@example.ie',
                'alt_email' => ' SAME@EXAMPLE.IE ',
            ]))
            ->assertSessionHasErrors('alt_email');

        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_update_ignores_current_email_but_blocks_another_active_contact(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service manager');
        $contact = Contact::factory()->forDealer($dealer)->create(['email' => 'current@example.ie']);
        Contact::factory()->forDealer($dealer)->create(['email' => 'other@example.ie']);

        $this->actingAs($user)
            ->put(route('app.contacts.update', $contact), $this->payload([
                'email' => 'CURRENT@EXAMPLE.IE',
            ]))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->from(route('app.contacts.edit', $contact))
            ->put(route('app.contacts.update', $contact), $this->payload([
                'email' => 'other@example.ie',
            ]))
            ->assertRedirect(route('app.contacts.edit', $contact))
            ->assertSessionHasErrors('email');

        $this->assertSame('current@example.ie', $contact->refresh()->email);
    }

    public function test_non_administrator_cannot_archive_or_restore_contacts(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $active = Contact::factory()->forDealer($dealer)->create(['status' => 'active']);
        $archived = Contact::factory()->forDealer($dealer)->create(['status' => 'archived']);

        $this->actingAs($user)
            ->patch(route('app.contacts.archive', $active))
            ->assertForbidden();

        $this->actingAs($user)
            ->patch(route('app.contacts.restore', $archived))
            ->assertForbidden();

        $this->assertSame('active', $active->refresh()->status);
        $this->assertSame('archived', $archived->refresh()->status);
    }

    public function test_administrator_can_archive_and_super_administrator_can_restore(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $superAdministrator = $this->dealerUser($dealer, 'super admin');
        $contact = Contact::factory()->forDealer($dealer)->create(['status' => 'active']);

        $this->actingAs($administrator)
            ->patch(route('app.contacts.archive', $contact))
            ->assertRedirectToRoute('app.contacts.show', $contact);
        $this->assertSame('archived', $contact->refresh()->status);

        $this->actingAs($superAdministrator)
            ->patch(route('app.contacts.restore', $contact))
            ->assertRedirectToRoute('app.contacts.show', $contact);
        $this->assertSame('active', $contact->refresh()->status);
    }

    public function test_restore_is_blocked_when_an_active_contact_uses_the_email(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $archived = Contact::factory()->forDealer($dealer)->create([
            'email' => 'duplicate@example.ie',
            'status' => 'archived',
        ]);
        Contact::factory()->forDealer($dealer)->create([
            'email' => 'duplicate@example.ie',
            'status' => 'active',
        ]);

        $this->actingAs($administrator)
            ->from(route('app.contacts.show', $archived))
            ->patch(route('app.contacts.restore', $archived))
            ->assertRedirect(route('app.contacts.show', $archived))
            ->assertSessionHasErrors([
                'email' => ActiveContactEmail::MESSAGE,
            ]);

        $this->assertSame('archived', $archived->refresh()->status);
    }

    public function test_contact_from_another_dealer_cannot_be_updated(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $contact = Contact::factory()->forDealer($otherDealer)->create();

        $this->actingAs($user)
            ->put(route('app.contacts.update', $contact), $this->payload())
            ->assertNotFound();
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'kind' => 'person',
            'type' => 'customer',
            'first_name' => 'Aoife',
            'last_name' => 'Murphy',
            'company_name' => '',
            'email' => 'aoife@example.ie',
            'alt_email' => '',
            'phone_number' => '071 555 0101',
            'mobile' => '087 555 0101',
            'address' => [
                'line_1' => '1 Main Street',
                'line_2' => '',
                'town' => 'Sligo',
                'county' => 'Sligo',
                'postcode' => 'F91 TEST',
                'country' => 'Ireland',
            ],
            'gdpr' => [
                'post' => false,
                'sms' => false,
                'email' => true,
                'phone' => false,
            ],
        ], $overrides);
    }
}
