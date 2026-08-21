<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\PaymentPartner;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class PaymentPartnerManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_only_dealer_administrators_can_manage_payment_partners(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.payment-partners.index'))
                ->assertOk();
        }

        foreach (['accounts', 'sales manager', 'service manager', 'parts advisor'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.payment-partners.index'))
                ->assertForbidden();
        }
    }

    public function test_index_is_dealer_scoped_filterable_and_supports_saved_views(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $matching = $this->partner($dealer, [
            'name' => 'Mapfre Warranty',
            'supports_warranty_claims' => true,
        ]);
        $this->partner($dealer, ['name' => 'Cash']);
        $this->partner($otherDealer, [
            'name' => 'Other Warranty',
            'supports_warranty_claims' => true,
        ]);

        $this->actingAs($user)
            ->get(route('app.payment-partners.index', [
                'search' => 'Mapfre',
                'capability' => 'warranty',
            ]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/PaymentPartners/Index')
                ->has('payment_partners.data', 1)
                ->where('payment_partners.data.0.id', $matching->id)
                ->where('list_view.listing_key', 'payment_partners')
                ->where('summary.warranty', 1));
    }

    public function test_administrator_can_create_a_partner_with_independent_capabilities(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $xeroId = 'ee8d90e2-4748-4b56-9bad-9786033ac4bb';

        $this->actingAs($user)
            ->post(route('app.payment-partners.store'), [
                'name' => 'Finance and Warranty Ltd',
                'email' => 'accounts@example.test',
                'phone_number' => '01 234 5678',
                'address' => [
                    'line_1' => '1 Main Street',
                    'line_2' => '',
                    'town' => 'Dublin',
                    'county' => 'Dublin',
                    'postcode' => 'D01 TEST',
                    'country' => 'Ireland',
                ],
                'supports_sales_finance' => true,
                'supports_warranty_claims' => true,
                'xero_contact_id' => $xeroId,
            ])
            ->assertSessionHasNoErrors();

        $partner = PaymentPartner::query()->sole();

        self::assertSame($dealer->id, $partner->dealer_id);
        self::assertTrue($partner->supports_sales_finance);
        self::assertTrue($partner->supports_warranty_claims);
        self::assertSame($xeroId, $partner->xero_contact_id);
        self::assertSame('Dublin', $partner->address['town']);
        self::assertSame($user->id, $partner->created_by_user_id);
    }

    public function test_existing_details_are_immutable_but_capabilities_and_xero_contact_can_change(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $partner = $this->partner($dealer, [
            'name' => 'Original Partner',
            'email' => 'original@example.test',
        ]);

        $this->actingAs($user)
            ->put(route('app.payment-partners.update', $partner), [
                'name' => 'Changed Name',
                'email' => 'changed@example.test',
                'supports_sales_finance' => true,
                'supports_warranty_claims' => false,
                'xero_contact_id' => '05456b69-b93f-454e-bf0a-0a488eb2302e',
            ])
            ->assertSessionHasNoErrors();

        $partner->refresh();
        self::assertSame('Original Partner', $partner->name);
        self::assertSame('original@example.test', $partner->email);
        self::assertTrue($partner->supports_sales_finance);
        self::assertFalse($partner->supports_warranty_claims);
        self::assertSame($user->id, $partner->updated_by_user_id);
    }

    public function test_archive_and_restore_preserve_job_card_references(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $partner = $this->partner($dealer, ['supports_warranty_claims' => true]);
        $jobCard = JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'warranty_partner_id' => $partner->id,
        ]);

        $this->actingAs($user)
            ->patch(route('app.payment-partners.archive', $partner))
            ->assertSessionHasNoErrors();

        self::assertSame('archived', $partner->refresh()->status);
        self::assertSame($partner->id, $jobCard->refresh()->warranty_partner_id);

        $this->actingAs($user)
            ->patch(route('app.payment-partners.restore', $partner))
            ->assertSessionHasNoErrors();

        self::assertSame('active', $partner->refresh()->status);
    }

    public function test_sales_finance_and_warranty_scopes_only_return_eligible_active_partners(): void
    {
        $dealer = Dealer::factory()->create();
        $finance = $this->partner($dealer, ['name' => 'Finance', 'supports_sales_finance' => true]);
        $warranty = $this->partner($dealer, ['name' => 'Warranty', 'supports_warranty_claims' => true]);
        $this->partner($dealer, [
            'name' => 'Archived both',
            'status' => 'archived',
            'supports_sales_finance' => true,
            'supports_warranty_claims' => true,
        ]);

        self::assertEquals([$finance->id], PaymentPartner::query()->forDealer($dealer->id)->salesFinance()->pluck('id')->all());
        self::assertEquals([$warranty->id], PaymentPartner::query()->forDealer($dealer->id)->warrantyProviders()->pluck('id')->all());
    }

    /** @param array<string, mixed> $attributes */
    private function partner(Dealer $dealer, array $attributes = []): PaymentPartner
    {
        return PaymentPartner::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'Payment partner '.$dealer->id,
            'status' => 'active',
            'address' => [],
            'supports_sales_finance' => false,
            'supports_warranty_claims' => false,
            ...$attributes,
        ]);
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }
}
