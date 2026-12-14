<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\DocumentSequence;
use App\Models\Lead;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\Quote;
use App\Models\QuoteTemplate;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class QuoteManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_quote_access_matches_lead_manager_roles(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['sales executive', 'sales manager', 'administrator', 'super admin', 'accounts', 'parts advisor', 'parts manager', 'service advisor', 'service manager'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.quotes.index'))
                ->assertOk();
        }

        foreach (['technician'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.quotes.index'))
                ->assertForbidden();
        }
    }

    public function test_existing_customers_can_be_quoted_and_failed_quotes_do_not_leave_a_lead(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $contact = Contact::factory()->forDealer($dealer)->create(['type' => 'customer', 'status' => 'active']);
        $seed = $this->lead($dealer);
        $payload = $this->validQuote($seed);
        unset($payload['lead_id']);
        $payload['contact_id'] = $contact->id;
        $this->actingAs($user)->get(route('app.quotes.create', ['contact_id' => $contact->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('initial_contact.id', $contact->id));
        self::assertFalse(Lead::query()->where('customer_id', $contact->id)->exists());
        $this->post(route('app.quotes.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $lead = Lead::query()->where('customer_id', $contact->id)->sole();
        self::assertSame($lead->id, Quote::query()->sole()->lead_id);
        $this->post(route('app.quotes.store'), $payload)->assertSessionHasNoErrors();
        self::assertSame(1, Lead::query()->where('customer_id', $contact->id)->count());
        $other = Contact::factory()->forDealer($dealer)->create(['type' => 'customer', 'status' => 'active']);
        $payload['contact_id'] = $other->id;
        $payload['lines'][0]['item_type'] = 'stock';
        $payload['lines'][0]['item_id'] = 999999;
        $this->post(route('app.quotes.store'), $payload)->assertSessionHasErrors();
        self::assertFalse(Lead::query()->where('customer_id', $other->id)->exists());
        $foreign = Contact::factory()->forDealer(Dealer::factory()->create())->create(['type' => 'customer', 'status' => 'active']);
        $payload['contact_id'] = $foreign->id;
        $this->get(route('app.quotes.create', ['contact_id' => $foreign->id]))->assertNotFound();
        $this->post(route('app.quotes.store'), $payload)->assertNotFound();
    }

    public function test_quote_uses_server_calculations_snapshots_sequence_and_does_not_move_stock(): void
    {
        $dealer = Dealer::factory()->create(['currency' => 'EUR']);
        $user = $this->dealerUser($dealer, 'sales executive');
        $lead = $this->lead($dealer);
        $part = $this->part($dealer, '7.000');

        $response = $this->actingAs($user)->post(route('app.quotes.store'), [
            ...$this->validQuote($lead),
            'lines' => [
                [
                    'item_type' => 'part',
                    'item_id' => $part->id,
                    'item_code' => $part->code,
                    'description' => $part->name,
                    'additional_description' => 'Front axle set',
                    'quantity' => '2.000',
                    'unit_price_net' => '100.00',
                    'discount_rate' => '10.00',
                    'vat_rate' => '23.00',
                ],
                [
                    'item_type' => 'freetype',
                    'item_id' => null,
                    'item_code' => '',
                    'description' => 'Delivery charge',
                    'additional_description' => '',
                    'quantity' => '1.000',
                    'unit_price_net' => '50.00',
                    'discount_rate' => '0.00',
                    'vat_rate' => '0.00',
                ],
            ],
        ]);

        $quote = Quote::query()->with('quoteLines')->sole();
        $response->assertRedirect(route('app.quotes.show', $quote));

        self::assertSame(1, $quote->number);
        self::assertSame(1, $quote->version);
        self::assertSame('QUOTE-0001', $quote->xero_id);
        self::assertSame('230.00', $quote->net_total);
        self::assertSame('41.40', $quote->vat_total);
        self::assertSame('271.40', $quote->gross_total);
        self::assertSame($lead->email, $quote->lead_email_snapshot);
        self::assertNull($quote->quoteLines->last()->item_id);
        self::assertSame('7.000', $part->refresh()->stock);
        self::assertDatabaseCount('part_inventory_movements', 0);
        self::assertSame(2, DocumentSequence::query()
            ->where('dealer_id', $dealer->id)
            ->where('family', 'quote')
            ->value('next_number'));
    }

    public function test_quote_can_be_started_from_a_viewed_stock_vehicle(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $lead = $this->lead($dealer);
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => '261-D-9001',
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'trim' => 'Luna',
            'sticker_price' => '24950.00',
            'status' => 'stock',
        ]);
        $vehicle->extra()->create([
            'colour' => 'Blue',
            'odometer' => 12000,
            'odometer_type' => 'km',
            'year' => 2026,
        ]);

        $this->actingAs($user)
            ->get(route('app.quotes.create', ['lead_id' => $lead->id, 'vehicle_id' => $vehicle->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Quotes/Form')
                ->where('initial_lead.id', $lead->id)
                ->where('initial_lines.0.item_type', 'stock')
                ->where('initial_lines.0.item_id', $vehicle->id)
                ->where('initial_lines.0.item_code', '261-D-9001')
                ->where('initial_lines.0.unit_price_net', '24950.00'));
    }

    public function test_edit_recalculates_the_same_quote_number_and_version(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $lead = $this->lead($dealer);

        $this->actingAs($user)->post(route('app.quotes.store'), $this->validQuote($lead));
        $quote = Quote::query()->with('quoteLines')->sole();
        $originalLineId = $quote->quoteLines->sole()->id;

        $response = $this->actingAs($user)->put(route('app.quotes.update', $quote), [
            ...$this->validQuote($lead),
            'reference' => 'UPDATED',
            'lines' => [[
                'item_type' => 'freetype',
                'item_id' => null,
                'item_code' => '',
                'description' => 'Updated package',
                'additional_description' => 'Same quote, revised value',
                'quantity' => '2.000',
                'unit_price_net' => '75.00',
                'discount_rate' => '0.00',
                'vat_rate' => '23.00',
            ]],
        ]);

        $response->assertRedirect(route('app.quotes.show', $quote));
        $quote->refresh()->load('quoteLines');
        self::assertSame(1, $quote->number);
        self::assertSame(1, $quote->version);
        self::assertSame('UPDATED', $quote->reference);
        self::assertSame('150.00', $quote->net_total);
        self::assertSame('34.50', $quote->vat_total);
        self::assertSame('184.50', $quote->gross_total);
        self::assertNotSame($originalLineId, $quote->quoteLines->sole()->id);
        self::assertSame(1, Quote::query()->count());
    }

    public function test_printing_a_quote_records_the_print_time_without_marking_it_as_emailed(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $lead = $this->lead($dealer);
        $quote = Quote::query()->create([
            'number' => 1,
            'version' => 1,
            'status' => 'draft',
            'document_date' => '2026-09-11',
            'date' => now('UTC'),
            'added_by' => $user->name,
            'lead_id' => $lead->id,
            'lead_name' => 'Niamh Kelly',
            'dealer_id' => $dealer->id,
            'xero_id' => 'QUOTE-0001',
            'note' => '',
            'created_by_user_id' => $user->id,
            'updated_by_user_id' => $user->id,
        ]);
        $updatedAt = $quote->updated_at;

        $this->actingAs($user)
            ->get(route('app.quotes.print', $quote))
            ->assertOk();

        $quote->refresh();
        self::assertNotNull($quote->printed_at);
        self::assertNull($quote->sent_at);
        self::assertTrue($updatedAt->equalTo($quote->updated_at));
    }

    public function test_quotes_items_documents_and_templates_are_tenant_scoped(): void
    {
        Storage::fake('local');
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $lead = $this->lead($dealer);
        $otherPart = $this->part($otherDealer, '4.000');

        $this->actingAs($user)->post(route('app.quotes.store'), [
            ...$this->validQuote($lead),
            'lines' => [[
                'item_type' => 'part',
                'item_id' => $otherPart->id,
                'item_code' => $otherPart->code,
                'description' => $otherPart->name,
                'additional_description' => '',
                'quantity' => '1.000',
                'unit_price_net' => '20.00',
                'discount_rate' => '0.00',
                'vat_rate' => '23.00',
            ]],
        ])->assertSessionHasErrors('lines.0.item_id');

        $this->actingAs($user)->post(route('app.quotes.store'), $this->validQuote($lead));
        $quote = Quote::query()->sole();

        $this->actingAs($user)->post(route('app.quotes.documents.store', $quote), [
            'category' => 'second_page',
            'file' => UploadedFile::fake()->create('terms.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $document = $quote->documents()->sole();
        Storage::disk('local')->assertExists($document->storage_key);
        $this->actingAs($user)
            ->get(route('app.quotes.documents.download', [$quote, $document]))
            ->assertOk();

        $this->actingAs($user)->post(route('app.quotes.templates.store'), [
            'title' => 'Retail vehicle template',
            'lines' => $this->validQuote($lead)['lines'],
        ])->assertRedirect();
        self::assertSame($dealer->id, QuoteTemplate::query()->sole()->dealer_id);

        $otherUser = $this->dealerUser($otherDealer, 'sales executive');
        $this->actingAs($otherUser)->get(route('app.quotes.show', $quote))->assertNotFound();
        $this->actingAs($otherUser)
            ->get(route('app.quotes.documents.download', [$quote, $document]))
            ->assertNotFound();
    }

    public function test_quote_index_is_dealer_scoped_and_uses_configurable_views(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $lead = $this->lead($dealer);
        $otherLead = $this->lead($otherDealer);

        $this->actingAs($user)->post(route('app.quotes.store'), $this->validQuote($lead));
        $this->actingAs($this->dealerUser($otherDealer, 'sales executive'))
            ->post(route('app.quotes.store'), $this->validQuote($otherLead));
        $quote = Quote::query()->where('dealer_id', $dealer->id)->sole();

        $this->actingAs($user)
            ->get(route('app.quotes.index', ['lead_id' => $lead->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Quotes/Index')
                ->has('quotes.data', 1)
                ->where('quotes.data.0.id', $quote->id)
                ->where('list_view.listing_key', 'quotes'));
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    private function lead(Dealer $dealer): Lead
    {
        return Lead::query()->create([
            'dealer_id' => $dealer->id,
            'first_name' => 'Niamh',
            'last_name' => 'Kelly',
            'email' => "niamh.{$dealer->id}@example.test",
            'mobile_number' => '0871234567',
            'phone_number' => '',
            'status' => 'active',
            'source' => 'walk_in',
            'address' => ['town' => 'Dublin', 'country' => 'Ireland'],
            'created_date' => now(),
            'custom' => [],
        ]);
    }

    private function part(Dealer $dealer, string $stock): Part
    {
        $part = Part::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'code' => 'QUOTE-'.$dealer->id,
            'name' => 'Brake pad set',
            'stock' => $stock,
        ]);
        PartExtra::query()->create([
            'id' => $part->id,
            'stock' => 0,
            'cost_price' => '40.00',
            'price' => '100.00',
            'retail_price' => '123.00',
            'retail_vat' => '23.00',
            'service_vat' => '13.50',
            'custom' => [],
        ]);

        return $part;
    }

    private function validQuote(Lead $lead): array
    {
        return [
            'lead_id' => $lead->id,
            'document_date' => '2026-08-21',
            'reference' => 'WEB-LEAD',
            'note' => 'Valid for seven days.',
            'apr_id' => null,
            'lines' => [[
                'item_type' => 'freetype',
                'item_id' => null,
                'item_code' => '',
                'description' => 'Vehicle package',
                'additional_description' => 'Customer specification',
                'quantity' => '1.000',
                'unit_price_net' => '100.00',
                'discount_rate' => '0.00',
                'vat_rate' => '23.00',
            ]],
        ];
    }
}
