<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Dealer;
use App\Models\EmailTemplate;
use App\Models\Keyboard;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\VehicleTypeLog;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class DealerAdministrationModulesTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_configuration_modules_are_restricted_to_administrators_and_scoped_to_their_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $admin = $this->dealerUser($dealer, 'administrator');
        $otherField = CustomField::query()->create([
            'dealer_id' => $otherDealer->id, 'name' => 'Other', 'section' => 'contacts', 'type' => 'text',
            'category' => 'General', 'options' => [], 'required' => 'no', 'status' => 'active',
        ]);

        foreach (['keyboards', 'stock-lists', 'vehicle-categories', 'custom-fields', 'email-templates'] as $route) {
            $this->actingAs($this->dealerUser($dealer, 'sales manager'))
                ->get(route("app.{$route}.index"))
                ->assertForbidden();

            $this->actingAs($admin)->get(route("app.{$route}.index"))->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('app.custom-fields.edit', $otherField))
            ->assertNotFound();
    }

    public function test_keyboard_management_enforces_two_active_boards_per_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $admin = $this->dealerUser($dealer, 'administrator');

        foreach (['Main board', 'Workshop board'] as $name) {
            $this->actingAs($admin)->post(route('app.keyboards.store'), [
                'name' => $name,
                'positions' => 20,
            ])->assertSessionHasNoErrors();
        }

        $this->actingAs($admin)->post(route('app.keyboards.store'), [
            'name' => 'Overflow board',
            'positions' => 10,
        ])->assertSessionHasErrors('name');

        $this->assertSame(2, Keyboard::query()->where('dealer_id', $dealer->id)->where('status', 'active')->count());
    }

    public function test_vehicle_category_creation_persists_reporting_flags_and_audit_log(): void
    {
        $dealer = Dealer::factory()->create();
        $admin = $this->dealerUser($dealer, 'administrator');

        $this->actingAs($admin)->post(route('app.vehicle-categories.store'), [
            'name' => 'Retail Used',
            'type' => 'used vehicle',
            'xero_purchase_code' => '500',
            'xero_sales_code' => '200',
            'include_current_stock_calc' => true,
            'include_days_in_stock_calc' => true,
            'include_vehicle_stock_calc' => true,
            'include_retail_average_calc' => false,
            'include_sold_days_in_stock_calc' => true,
        ])->assertSessionHasNoErrors();

        $category = VehicleType::query()->sole();
        $this->assertFalse($category->include_retail_average_calc);
        $this->assertSame('500', $category->xero_p_code);
        $this->assertDatabaseHas('vehicle_type_logs', [
            'vehicle_type_id' => $category->id,
            'user_id' => $admin->id,
            'action' => 'create',
        ]);
        $this->assertInstanceOf(VehicleTypeLog::class, VehicleTypeLog::query()->sole());
    }

    public function test_custom_field_is_rendered_and_persisted_by_field_name_on_contacts(): void
    {
        $dealer = Dealer::factory()->create();
        $admin = $this->dealerUser($dealer, 'administrator');
        $sales = $this->dealerUser($dealer, 'sales executive');

        $this->actingAs($admin)->post(route('app.custom-fields.store'), [
            'name' => 'Preferred colour',
            'section' => 'contacts',
            'type' => 'dropdown',
            'category' => 'Preferences',
            'required' => true,
            'options' => "Blue\nGreen",
        ])->assertSessionHasNoErrors();

        $field = CustomField::query()->sole();

        $this->actingAs($sales)->get(route('app.contacts.create'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Contacts/Form')
                ->where('custom_fields.0.name', 'Preferred colour')
                ->where('custom_fields.0.required', true));

        $this->actingAs($sales)->post(route('app.contacts.store'), $this->contactPayload([
            'custom_fields' => [$field->id => 'Green'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Green', Contact::query()->sole()->custom['Preferred colour']);
    }

    public function test_legacy_custom_field_option_objects_are_normalized_for_forms(): void
    {
        $dealer = Dealer::factory()->create();
        $sales = $this->dealerUser($dealer, 'sales executive');

        CustomField::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'Purchase Type',
            'section' => 'current stock',
            'type' => 'dropdown',
            'category' => 'Vehicle',
            'options' => [
                ['name' => 'Normal Purchase', 'value' => 'Normal Purchase'],
                ['name' => 'Trade In', 'value' => 'trade-in'],
                ['name' => 'Name fallback', 'value' => ''],
            ],
            'required' => 'no',
            'status' => 'active',
        ]);

        $this->actingAs($sales)
            ->get(route('app.vehicles.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Vehicles/Form')
                ->where('custom_fields.0.options', [
                    'Normal Purchase',
                    'trade-in',
                    'Name fallback',
                ]));
    }

    public function test_email_template_alias_must_be_unique_inside_the_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $admin = $this->dealerUser($dealer, 'administrator');
        EmailTemplate::query()->create([
            'dealer_id' => $otherDealer->id, 'name' => 'Sales Invoice', 'subject' => 'Other',
            'content' => '<p>Other</p>', 'alias' => 'sales-invoice', 'status' => 'active',
        ]);

        $payload = [
            'name' => 'Sales Invoice', 'subject' => 'Your invoice', 'content' => '<p>Hello [NAME]</p>',
            'reply_address' => 'sales@example.ie', 'alias' => 'sales-invoice',
        ];
        $this->actingAs($admin)->post(route('app.email-templates.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('app.email-templates.store'), $payload)->assertSessionHasErrors('alias');

        $this->assertSame(1, EmailTemplate::query()->where('dealer_id', $dealer->id)->count());
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create(['permissions' => $accessLevel, 'type' => $accessLevel]);
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function contactPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'kind' => 'person', 'type' => 'customer', 'first_name' => 'Ava', 'last_name' => 'Murphy',
            'company_name' => '', 'email' => 'ava@example.ie', 'phone_number' => '01234567', 'mobile' => '0871234567',
            'address' => ['line_1' => '1 Main Street', 'line_2' => '', 'town' => 'Dublin', 'county' => 'Dublin', 'postcode' => '', 'country' => 'Ireland'],
            'gdpr' => ['post' => false, 'sms' => true, 'email' => true, 'phone' => true],
        ], $overrides);
    }
}
