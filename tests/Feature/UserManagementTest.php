<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
        Schema::create('target_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('dealer_id');
            $table->string('description')->nullable();
            $table->dateTime('start');
            $table->dateTime('end');
            $table->string('color')->nullable();
            $table->string('group_id')->nullable();
            $table->string('type')->nullable();
            $table->string('notes')->nullable();
        });
    }

    public function test_only_dealer_administrators_can_access_user_management(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.users.index'))
                ->assertOk();
        }

        foreach (['accounts', 'sales manager', 'service manager'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.users.index'))
                ->assertForbidden();
        }

        $this->actingAs($this->dealerUser($dealer, 'technician'))
            ->get(route('app.users.index'))
            ->assertForbidden();
    }

    public function test_user_index_is_dealer_scoped_and_supports_system_views(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator', ['name' => 'Current administrator']);
        $technician = $this->dealerUser($dealer, 'technician', [
            'name' => 'Workshop Technician',
            'type' => 'technician',
            'permissions' => 'service advisor',
        ]);
        $this->dealerUser($otherDealer, 'administrator', ['name' => 'Other dealer user']);

        $this->actingAs($administrator)
            ->get(route('app.users.index', ['search' => 'Workshop']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Users/Index')
                ->has('users.data', 1)
                ->where('users.data.0.id', $technician->id)
                ->where('users.data.0.operational_role', 'technician')
                ->where('users.data.0.access_level', 'service advisor')
                ->where('list_view.listing_key', 'users')
                ->where('summary.active', 2));
    }

    public function test_administrator_can_create_user_with_distinct_role_and_access_and_a_one_time_password(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');

        $response = $this->actingAs($administrator)
            ->post(route('app.users.store'), [
                'first_name' => '  Alex ',
                'last_name' => ' Morgan  ',
                'email' => '  ALEX@example.ie ',
                'operational_role' => 'sales executive',
                'access_level' => 'sales manager',
                'colour' => '#20A8C1',
                'pin' => '',
                'clear_pin' => false,
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('temporary_password');

        $created = User::query()->where('email', 'alex@example.ie')->sole();
        $temporaryPassword = $response->getSession()->get('temporary_password');

        self::assertSame($dealer->id, $created->dealer_id);
        self::assertSame('Alex Morgan', $created->name);
        self::assertSame('sales executive', $created->type);
        self::assertSame('sales manager', $created->permissions);
        self::assertTrue($created->password_reset_required);
        self::assertIsString($temporaryPassword);
        self::assertTrue(Hash::check($temporaryPassword, $created->password));
    }

    public function test_only_technicians_can_receive_a_hashed_pin(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');

        $this->actingAs($administrator)
            ->post(route('app.users.store'), [
                ...$this->validUserData(),
                'operational_role' => 'sales executive',
                'pin' => '1234',
            ])
            ->assertSessionHasErrors('pin');

        $this->actingAs($administrator)
            ->post(route('app.users.store'), [
                ...$this->validUserData(),
                'email' => 'technician@example.ie',
                'operational_role' => 'technician',
                'access_level' => 'technician',
                'pin' => '4826',
            ])
            ->assertSessionHasNoErrors();

        $technician = User::query()->where('email', 'technician@example.ie')->sole();

        self::assertNotSame('4826', $technician->getRawOriginal('pin'));
        self::assertTrue(Hash::check('4826', $technician->getRawOriginal('pin')));
        self::assertSame(1, $technician->display_order);
        self::assertArrayNotHasKey('pin', $technician->toArray());
    }

    public function test_administrator_can_manage_weekly_technician_hours_with_dealer_scope(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $technician = $this->dealerUser($dealer, 'technician', ['type' => 'technician']);
        $foreignTechnician = $this->dealerUser($otherDealer, 'technician', ['type' => 'technician']);
        $hours = collect(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'])
            ->mapWithKeys(fn (string $day): array => [$day => [
                'available' => $day === 'mon' ? 8 : 0,
                'unavailable' => $day === 'mon' ? 1 : 0,
                'holiday' => 0,
            ]])->all();

        $this->actingAs($administrator)
            ->putJson(route('app.users.hours.update', $technician), [
                'week_start' => '2026-08-24',
                'carry_over' => false,
                'hours' => $hours,
            ])
            ->assertOk()
            ->assertJsonPath('hours.mon.available', 8)
            ->assertJsonPath('hours.mon.unavailable', 1);

        $this->assertDatabaseCount('target_hours', 2);
        $this->actingAs($administrator)
            ->getJson(route('app.users.hours.show', $foreignTechnician))
            ->assertNotFound();
    }

    public function test_administrator_cannot_manage_another_dealer_or_grant_super_admin_access(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $otherUser = $this->dealerUser($otherDealer, 'sales executive');

        $this->actingAs($administrator)
            ->patch(route('app.users.archive', $otherUser))
            ->assertNotFound();

        $this->actingAs($administrator)
            ->post(route('app.users.store'), [
                ...$this->validUserData(),
                'access_level' => 'super admin',
            ])
            ->assertSessionHasErrors('access_level');

        self::assertSame('active', $otherUser->refresh()->status);
    }

    public function test_users_can_be_archived_restored_and_have_passwords_reset_with_audit_data(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $managedUser = $this->dealerUser($dealer, 'sales executive');

        $reset = $this->actingAs($administrator)
            ->patch(route('app.users.reset-password', $managedUser))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('temporary_password');

        $managedUser->refresh();
        self::assertTrue(Hash::check($reset->getSession()->get('temporary_password'), $managedUser->password));
        self::assertSame($administrator->id, $managedUser->password_reset_by_user_id);
        self::assertNotNull($managedUser->password_reset_at);

        $this->actingAs($administrator)
            ->patch(route('app.users.archive', $managedUser))
            ->assertSessionHasNoErrors();

        $managedUser->refresh();
        self::assertSame('archived', $managedUser->status);
        self::assertSame($administrator->id, $managedUser->archived_by_user_id);
        self::assertFalse($managedUser->canAccessApp());

        $this->actingAs($administrator)
            ->patch(route('app.users.restore', $managedUser))
            ->assertSessionHasNoErrors();

        self::assertSame('active', $managedUser->refresh()->status);
        self::assertNull($managedUser->archived_by_user_id);

        $this->actingAs($administrator)
            ->patch(route('app.users.archive', $administrator))
            ->assertForbidden();
    }

    public function test_technician_order_only_accepts_the_complete_current_dealer_list(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $first = $this->dealerUser($dealer, 'technician', ['display_order' => 1]);
        $second = $this->dealerUser($dealer, 'technician', ['display_order' => 2]);
        $other = $this->dealerUser($otherDealer, 'technician', ['display_order' => 1]);

        $this->actingAs($administrator)
            ->patch(route('app.users.technicians.order'), [
                'user_ids' => [$second->id, $first->id],
            ])
            ->assertSessionHasNoErrors();

        self::assertSame(1, $second->refresh()->display_order);
        self::assertSame(2, $first->refresh()->display_order);
        self::assertSame(1, $other->refresh()->display_order);

        $this->actingAs($administrator)
            ->patch(route('app.users.technicians.order'), [
                'user_ids' => [$first->id],
            ])
            ->assertSessionHasErrors('user_ids');
    }

    /** @param array<string, mixed> $attributes */
    private function dealerUser(Dealer $dealer, string $accessLevel, array $attributes = []): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
            ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function validUserData(): array
    {
        return [
            'first_name' => 'Taylor',
            'last_name' => 'Kelly',
            'email' => 'taylor@example.ie',
            'operational_role' => 'sales executive',
            'access_level' => 'sales executive',
            'colour' => '#20A8C1',
            'pin' => '',
            'clear_pin' => false,
        ];
    }
}
