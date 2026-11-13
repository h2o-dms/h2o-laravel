<?php

namespace Tests\Feature;

use App\Integrations\DealerIntegrationSettings;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class ContactDepositManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createTestSchedules();
    }

    public function test_recording_a_receipt_uses_the_current_dealer_and_actor_and_shows_history(): void
    {
        [$dealer, $user, $contact] = $this->context();
        Integration::query()->create(['dealer_id' => $dealer->id, 'name' => 'intXeroContactDepositsCode', 'value' => '820']);
        $this->actingAs($user)->post(route('app.contacts.deposits.store', $contact), [
            ...$this->payload(), 'note' => str_repeat('n', 50),
            'dealer_id' => 999, 'user_id' => 999, 'xero_status' => 'sent', 'created' => '2000-01-01',
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('app.contacts.show', $contact);

        $receipt = ContactDeposit::query()->sole();
        self::assertSame($dealer->id, $receipt->dealer_id);
        self::assertSame($user->id, $receipt->user_id);
        self::assertSame($user->name, $receipt->user_name);
        self::assertSame('250.50', $receipt->amount);
        self::assertSame('not_sent', $receipt->xero_status);
        self::assertTrue($receipt->created->isToday());
        $this->actingAs($user)->get(route('app.contacts.show', $contact))->assertInertia(fn (Assert $page): Assert => $page
            ->component('App/Contacts/Show')->has('deposits.data', 1)
            ->where('deposits.data.0.amount', '250.50')->where('deposits.data.0.xero_status', 'not_sent')
            ->where('deposit_defaults.cost_code', '820')->where('actions.deposit_url', route('app.contacts.deposits.store', $contact)));
    }

    public function test_retrying_the_same_request_records_only_one_receipt_and_rejects_changed_details(): void
    {
        [, $user, $contact] = $this->context();
        $data = $this->payload();
        $url = route('app.contacts.deposits.store', $contact);
        $this->actingAs($user)->postJson($url, $data)->assertRedirect();
        $this->postJson($url, $data)->assertRedirect();
        $this->postJson($url, [...$data, 'amount' => '300.00'])->assertUnprocessable()->assertJsonValidationErrors('request_uuid');
        $second = Contact::factory()->forDealer($user->dealer_id)->create();
        $this->postJson(route('app.contacts.deposits.store', $second), $data)->assertUnprocessable()->assertJsonValidationErrors('request_uuid');
        $this->assertDatabaseCount('contact_deposits', 1);
    }

    public function test_record_and_send_deposit_requires_an_active_connection_and_explicit_choice(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $user->update(['permissions' => 'administrator']);
        Http::fake();
        $url = route('app.contacts.deposits.store', $contact);

        $this->actingAs($user)->post($url, [...$this->payload(), 'send_to_xero' => true])->assertSessionMissing('xero_export');
        app(DealerIntegrationSettings::class)->connectXero($dealer->id, 'tenant', 'token');
        $this->post($url, $this->payload())->assertSessionMissing('xero_export');
        $this->post($url, [...$this->payload(), 'send_to_xero' => true])->assertSessionHas('xero_export');
        $this->assertDatabaseCount('contact_deposits', 3);
        Http::assertNothingSent();
    }

    public function test_invalid_amount_precision_codes_and_request_ids_are_rejected(): void
    {
        [, $user, $contact] = $this->context();
        foreach ([['amount', '0'], ['amount', '-1'], ['amount', '1.001'], ['amount', '100000000'], ['note', str_repeat('n', 51)], ['cost_code', ''], ['request_uuid', 'bad']] as [$key, $value]) {
            $this->actingAs($user)->postJson(route('app.contacts.deposits.store', $contact), [...$this->payload(), $key => $value])
                ->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $this->assertDatabaseCount('contact_deposits', 0);
    }

    public function test_receipts_are_dealer_scoped_and_technicians_cannot_record_them(): void
    {
        [, $user, $contact] = $this->context();
        $foreign = Contact::factory()->forDealer(Dealer::factory()->create())->create();
        $this->actingAs($user)->postJson(route('app.contacts.deposits.store', $foreign), $this->payload())->assertNotFound();
        $technician = User::factory()->forDealer($user->dealer_id)->create(['type' => 'technician', 'permissions' => 'technician']);
        $this->actingAs($technician)->postJson(route('app.contacts.deposits.store', $contact), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('contact_deposits', 0);
    }

    public function test_archived_contacts_keep_receipt_history_but_cannot_receive_new_deposits(): void
    {
        [, $user, $contact] = $this->context();
        $this->actingAs($user)->postJson(route('app.contacts.deposits.store', $contact), $this->payload())->assertRedirect();
        $contact->update(['status' => 'archived']);
        $this->get(route('app.contacts.show', $contact))->assertInertia(fn (Assert $page): Assert => $page->has('deposits.data', 1)->where('actions.deposit_url', null));
        $this->postJson(route('app.contacts.deposits.store', $contact), $this->payload())->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertDatabaseCount('contact_deposits', 1);
    }

    public function test_history_pagination_total_and_imported_xero_references_exclude_deleted_and_foreign_receipts(): void
    {
        [$dealer, $user, $contact] = $this->context();
        for ($i = 0; $i < 11; $i++) {
            ContactDeposit::query()->create(['dealer_id' => $dealer->id, 'contact_id' => $contact->id, 'user_id' => $user->id,
                'amount' => '10.00', 'cost_code' => '820', 'created' => '2026-10-01 10:00:00', 'status' => 'active',
                'xero_status' => 'sent', 'xero_invoice_number' => 'DEP-'.$i, 'sent' => '2026-10-01 11:00:00']);
        }
        $base = ContactDeposit::query()->first()->getAttributes();
        unset($base['id']);
        ContactDeposit::query()->create([...$base, 'status' => 'deleted', 'amount' => '900.00']);
        ContactDeposit::query()->create([...$base, 'dealer_id' => Dealer::factory()->create()->id, 'amount' => '800.00']);
        $this->actingAs($user)->get(route('app.contacts.show', $contact))->assertInertia(fn (Assert $page): Assert => $page
            ->has('deposits.data', 10)->where('deposits.total', 11)->where('deposit_total', '110')
            ->where('deposits.data.0.xero_reference', 'DEP-10')->where('deposits.data.0.xero_status', 'sent'));
        $this->get(route('app.contacts.show', ['contact' => $contact, 'deposits_page' => 2]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('deposits.data', 1)->where('deposits.total', 11));
    }

    private function context(): array
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['type' => 'accounts', 'permissions' => 'accounts']);

        return [$dealer, $user, Contact::factory()->forDealer($dealer)->create()];
    }

    private function payload(): array
    {
        return ['amount' => '250.50', 'note' => 'Deposit', 'cost_code' => '820', 'bank_code' => '090', 'bank_name' => 'Bank', 'request_uuid' => (string) Str::uuid()];
    }
}
