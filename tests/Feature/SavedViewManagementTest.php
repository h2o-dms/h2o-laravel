<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Dealer;
use App\Models\SavedView;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class SavedViewManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_each_listing_gets_an_immutable_standard_view(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        Contact::factory()->forDealer($dealer)->create();

        $this->actingAs($user)
            ->get(route('app.contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Contacts/Index')
                ->where('list_view.listing_key', 'contacts')
                ->where('list_view.views.0.title', 'Standard View')
                ->where('list_view.views.0.is_system', true)
                ->where('list_view.selected_columns.0.key', 'contact'));

        $standard = SavedView::query()->sole();

        $this->assertTrue($standard->is_default);
        $this->assertFalse($user->can('update', $standard));
        $this->assertFalse($user->can('delete', $standard));
    }

    public function test_user_can_create_order_and_select_a_private_view(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');

        $this->actingAs($user)
            ->post(route('app.views.store'), [
                'title' => 'Phone first',
                'listing_key' => 'contacts',
                'columns' => ['phone', 'contact', 'email'],
                'visibility' => 'private',
                'shared_user_ids' => [],
            ])
            ->assertSessionHasNoErrors();

        $view = SavedView::query()->where('title', 'Phone first')->sole();

        $this->assertSame($user->id, $view->owner_id);
        $this->assertSame(['phone', 'contact', 'email'], $view->columns);

        $this->actingAs($user)
            ->put(route('app.views.preference'), [
                'listing_key' => 'contacts',
                'view_id' => $view->id,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('app.contacts.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('list_view.selected_view_id', $view->id)
                ->where('list_view.selected_columns.0.key', 'phone')
                ->where('list_view.selected_columns.1.key', 'contact')
                ->where('list_view.selected_columns.2.key', 'email'));

        $this->assertDatabaseHas('user_view_preferences', [
            'user_id' => $user->id,
            'listing_key' => 'contacts',
            'view_id' => $view->id,
        ]);
    }

    public function test_private_and_selected_views_are_only_visible_to_the_right_users(): void
    {
        $dealer = Dealer::factory()->create();
        $owner = $this->dealerUser($dealer, 'sales executive');
        $sharedUser = $this->dealerUser($dealer, 'accounts');
        $otherUser = $this->dealerUser($dealer, 'service advisor');

        $private = $this->savedView($dealer, $owner, ['title' => 'Private']);
        $selected = $this->savedView($dealer, $owner, [
            'title' => 'Shared selectively',
            'visibility' => 'selected',
        ]);
        $selected->sharedUsers()->attach($sharedUser);

        $this->actingAs($sharedUser)
            ->get(route('app.contacts.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('list_view.views', fn ($views) => $views
                    ->contains('id', $selected->id)
                    && ! $views->contains('id', $private->id)));

        $this->actingAs($otherUser)
            ->put(route('app.views.preference'), [
                'listing_key' => 'contacts',
                'view_id' => $selected->id,
            ])
            ->assertNotFound();
    }

    public function test_owner_and_administrator_can_manage_custom_views_but_other_users_cannot(): void
    {
        $dealer = Dealer::factory()->create();
        $owner = $this->dealerUser($dealer, 'sales executive');
        $other = $this->dealerUser($dealer, 'accounts');
        $administrator = $this->dealerUser($dealer, 'administrator');
        $view = $this->savedView($dealer, $owner);

        $this->actingAs($other)
            ->put(route('app.views.update', $view), $this->payload(['title' => 'No access']))
            ->assertForbidden();

        $this->actingAs($owner)
            ->put(route('app.views.update', $view), $this->payload(['title' => 'Owner update']))
            ->assertSessionHasNoErrors();

        $this->actingAs($administrator)
            ->delete(route('app.views.destroy', $view))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('views', ['id' => $view->id]);
    }

    public function test_view_rejects_unknown_columns_and_cross_dealer_share_targets(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $outsideUser = $this->dealerUser($otherDealer, 'sales executive');

        $this->actingAs($user)
            ->post(route('app.views.store'), $this->payload([
                'columns' => ['contact', 'password'],
            ]))
            ->assertSessionHasErrors('columns');

        $this->actingAs($user)
            ->post(route('app.views.store'), $this->payload([
                'title' => 'Invalid share',
                'visibility' => 'selected',
                'shared_user_ids' => [$outsideUser->id],
            ]))
            ->assertSessionHasErrors('shared_user_ids');

        $this->assertDatabaseMissing('views', ['title' => 'Invalid share']);
    }

    public function test_custom_field_can_be_selected_and_its_legacy_value_is_displayed(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $field = CustomField::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'Customer tier',
            'section' => 'contacts',
            'status' => 'active',
            'type' => 'text',
            'category' => 'CRM',
            'options' => '[]',
            'required' => 'no',
        ]);
        $contact = Contact::factory()->forDealer($dealer)->create([
            'custom' => ['Customer tier' => 'Gold'],
        ]);
        $customKey = "custom_field_{$field->id}";

        $this->actingAs($user)
            ->get(route('app.views.index', ['listing' => 'contacts']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('listings.3.key', 'contacts')
                ->where('listings.3.columns', fn ($columns) => $columns->contains(
                    fn (array $column): bool => $column['key'] === $customKey
                        && $column['label'] === 'Customer tier'
                        && $column['group'] === 'Custom fields',
                )));

        $this->actingAs($user)
            ->post(route('app.views.store'), [
                'title' => 'Customer tiers',
                'listing_key' => 'contacts',
                'columns' => ['contact', $customKey],
                'visibility' => 'private',
                'shared_user_ids' => [],
            ])
            ->assertSessionHasNoErrors();

        $view = SavedView::query()->where('title', 'Customer tiers')->sole();

        $this->actingAs($user)
            ->put(route('app.views.preference'), [
                'listing_key' => 'contacts',
                'view_id' => $view->id,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('app.contacts.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('list_view.selected_columns.1.key', $customKey)
                ->where('contacts.data.0.id', $contact->id)
                ->where("contacts.data.0.custom_fields.{$customKey}", 'Gold'));
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    private function savedView(Dealer $dealer, User $owner, array $overrides = []): SavedView
    {
        return SavedView::query()->create(array_merge([
            'dealer_id' => $dealer->id,
            'owner_id' => $owner->id,
            'title' => 'My view',
            'listing_key' => 'contacts',
            'columns' => ['contact', 'email'],
            'visibility' => 'private',
            'is_system' => false,
            'is_default' => false,
            'status' => 'active',
            'legacy_created_by' => (string) $owner->id,
            'legacy_section' => 'contacts',
            'legacy_fields' => [],
            'legacy_share' => [],
        ], $overrides));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Updated view',
            'listing_key' => 'contacts',
            'columns' => ['contact', 'email'],
            'visibility' => 'private',
            'shared_user_ids' => [],
        ], $overrides);
    }
}
