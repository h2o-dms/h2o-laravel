<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\LeadPipeline;
use App\Models\LeadVehicle;
use App\Models\Note;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class LeadManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_only_approved_sales_roles_and_administrators_can_access_lead_manager(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['sales executive', 'sales manager', 'administrator', 'super admin', 'accounts', 'service manager', 'service advisor', 'parts advisor', 'parts manager'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.leads.index'))
                ->assertOk();
        }

        foreach (['technician'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.leads.index'))
                ->assertForbidden();
        }
    }

    public function test_lead_index_is_scoped_to_the_current_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $visibleLead = Lead::factory()->forDealer($dealer)->create();
        Lead::factory()->forDealer($otherDealer)->create();

        $this->actingAs($user)
            ->get(route('app.leads.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Leads/Index')
                ->has('leads.data', 1)
                ->where('leads.data.0.id', $visibleLead->id));
    }

    public function test_lead_migrations_retire_the_old_board_and_keep_valid_closed_assignments(): void
    {
        $dealer = Dealer::factory()->create();
        $stage = ['dealer_id' => $dealer->id, 'name' => 'Converted', 'colour' => '#63C5D7', 'status' => 'active'];
        $legacy = LeadPipeline::query()->create($stage + ['board' => 'converted', 'display_order' => 1, 'is_default' => true]);
        $moved = LeadPipeline::query()->create($stage + ['board' => 'closed', 'display_order' => 1, 'is_default' => false]);
        $valid = LeadPipeline::query()->create($stage + ['board' => 'closed', 'display_order' => 3, 'is_default' => false]);
        $converted = Lead::factory()->forDealer($dealer)->create(['status' => 'converted', 'pipeline_id' => $legacy->id, 'pipeline_order' => 2]);
        $previouslyMigrated = Lead::factory()->forDealer($dealer)->create(['status' => 'closed', 'pipeline_id' => $moved->id, 'converted_at' => now()]);
        $manuallyAssigned = Lead::factory()->forDealer($dealer)->create(['status' => 'closed', 'pipeline_id' => $valid->id, 'pipeline_order' => 2, 'converted_at' => now()]);
        $oldLead = Lead::factory()->forDealer($dealer)->create(['status' => 'open']);

        (require database_path('migrations/2026_12_14_110000_use_active_and_closed_lead_boards.php'))->up();
        (require database_path('migrations/2026_12_14_120000_retire_converted_lead_pipelines.php'))->up();

        $this->assertDatabaseHas('job_card_pipelines', ['id' => $legacy->id, 'board' => 'converted', 'status' => 'deleted']);
        $this->assertDatabaseHas('job_card_pipelines', ['id' => $moved->id, 'board' => 'converted', 'status' => 'deleted']);
        $this->assertDatabaseHas('job_card_pipelines', ['id' => $valid->id, 'board' => 'closed', 'status' => 'active']);
        $this->assertDatabaseHas('leads', ['id' => $converted->id, 'status' => 'closed', 'pipeline_id' => null, 'pipeline_order' => 0]);
        $this->assertDatabaseHas('leads', ['id' => $previouslyMigrated->id, 'status' => 'closed', 'pipeline_id' => null]);
        $this->assertDatabaseHas('leads', ['id' => $manuallyAssigned->id, 'pipeline_id' => $valid->id, 'pipeline_order' => 2]);
        $this->assertNotNull($converted->fresh()->converted_at);
        $this->assertSame('active', $oldLead->fresh()->status);
        $id = DB::table('leads')->insertGetId(['dealer_id' => $dealer->id]);
        $this->assertSame('active', DB::table('leads')->where('id', $id)->value('status'));
    }

    public function test_board_orders_moves_and_retires_pipelines_without_crossing_dealers_or_statuses(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'sales executive');
        $columns = [];
        foreach ([['Inbox', 'active', true], ['Enquiry', 'active', false], ['Lost', 'closed', true], ['Converted', 'closed', false]] as [$name, $board, $default]) {
            $columns[$board][] = LeadPipeline::query()->create(['dealer_id' => $dealer->id, 'name' => $name, 'board' => $board, 'is_default' => $default, 'status' => 'active']);
        }
        [$inbox, $enquiry] = $columns['active'];
        $foreignStage = LeadPipeline::query()->create(['dealer_id' => $other->id, 'name' => 'Other', 'board' => 'active']);
        $lead = Lead::factory()->forDealer($dealer)->create(['salesperson_id' => $actor->id]);
        $second = Lead::factory()->forDealer($dealer)->create(['pipeline_id' => $enquiry->id]);
        $foreignLead = Lead::factory()->forDealer($other)->create();

        self::assertSame($inbox->id, $lead->pipeline_id);
        $this->actingAs($actor)->get(route('app.leads.board', ['mine' => 1]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Leads/Board')
            ->where('boards.0.columns.0.cards.0.id', $lead->id)
            ->where('boards.0.columns.1.total', 0));
        $this->patch(route('app.leads.board.move', $foreignLead), ['pipeline_id' => $enquiry->id])->assertNotFound();
        foreach ([$foreignStage, $columns['closed'][0]] as $invalid) {
            $this->patch(route('app.leads.board.move', $lead), ['pipeline_id' => $invalid->id])->assertSessionHasErrors('pipeline_id');
        }

        $this->patch(route('app.leads.board.move', $lead), ['pipeline_id' => $enquiry->id, 'before_id' => $second->id])->assertSessionHasNoErrors();
        $order = ['board' => 'active', 'ids' => [$enquiry->id, $inbox->id]];
        $this->patch(route('app.leads.board.pipelines.order'), $order)->assertForbidden();
        $this->actingAs($this->dealerUser($dealer, 'administrator'))
            ->patch(route('app.leads.board.pipelines.order'), $order)->assertSessionHasNoErrors();
        $this->get(route('app.leads.board'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('boards.0.columns.0.id', $enquiry->id)
            ->where('boards.0.columns.0.cards.0.id', $lead->id)
            ->where('boards.0.columns.0.cards.1.id', $second->id));

        $this->patchJson(route('app.leads.close', $lead))->assertNoContent();
        self::assertSame($columns['closed'][0]->id, $lead->fresh()->pipeline_id);
        $this->delete(route('app.leads.board.pipelines.destroy', $enquiry))->assertSessionHasNoErrors();
        self::assertSame($inbox->id, $second->fresh()->pipeline_id);
        self::assertSame('deleted', $enquiry->fresh()->status);

        $this->delete(route('app.leads.board.pipelines.destroy', $inbox))->assertSessionHasNoErrors();
        self::assertNull($second->fresh()->pipeline_id);
        $this->post(route('app.leads.board.pipelines.store'), ['board' => 'active', 'name' => 'Ready', 'colour' => '#63C5D7', 'is_default' => true])->assertSessionHasNoErrors();
        self::assertSame('Ready', LeadPipeline::query()->findOrFail($second->fresh()->pipeline_id)->name);
        $this->patchJson(route('app.leads.convert', $second))->assertNoContent();
        self::assertSame($columns['closed'][1]->id, $second->fresh()->pipeline_id);
    }

    public function test_authorized_user_can_create_an_open_lead_with_a_valid_source(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');

        $response = $this->actingAs($user)->post(route('app.leads.store'), $this->payload([
            'email' => '  AOIFE@EXAMPLE.IE ',
            'source' => 'walk-in',
            'salesperson_id' => $user->id,
        ]));

        $lead = Lead::query()->sole();

        $response->assertRedirectToRoute('app.leads.show', $lead);
        $this->assertSame($dealer->id, $lead->dealer_id);
        $this->assertSame('active', $lead->status);
        $this->assertSame('walk-in', $lead->source);
        $this->assertSame('aoife@example.ie', $lead->email);
    }

    public function test_invalid_source_and_cross_dealer_salesperson_are_rejected(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $otherSalesperson = $this->dealerUser($otherDealer, 'sales executive');

        $this->actingAs($user)
            ->post(route('app.leads.store'), $this->payload([
                'source' => 'social-media',
                'salesperson_id' => $otherSalesperson->id,
            ]))
            ->assertSessionHasErrors(['source', 'salesperson_id']);

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_closed_lead_is_terminal_and_cannot_be_edited_or_converted(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $lead = Lead::factory()->forDealer($dealer)->create();

        $this->actingAs($user)
            ->patch(route('app.leads.close', $lead))
            ->assertRedirectToRoute('app.leads.show', $lead);

        $this->assertSame('closed', $lead->refresh()->status);
        $this->assertNotNull($lead->closed_at);

        $this->actingAs($user)
            ->put(route('app.leads.update', $lead), $this->payload())
            ->assertForbidden();
        $this->actingAs($user)
            ->patch(route('app.leads.convert', $lead))
            ->assertForbidden();
    }

    public function test_conversion_creates_and_links_a_customer_contact(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $lead = Lead::factory()->forDealer($dealer)->create([
            'first_name' => 'Niamh',
            'last_name' => 'Kelly',
            'email' => 'niamh@example.ie',
            'mobile_number' => '0871112222',
        ]);

        $this->actingAs($user)
            ->patch(route('app.leads.convert', $lead))
            ->assertRedirectToRoute('app.leads.show', $lead);

        $lead->refresh();
        $contact = Contact::query()->sole();

        $this->assertSame('closed', $lead->status);
        $this->assertSame($contact->id, $lead->customer_id);
        $this->assertSame('customer', $contact->type);
        $this->assertSame($dealer->id, $contact->dealer_id);
        $this->assertNotNull($lead->converted_at);
    }

    public function test_conversion_reuses_matching_contact_and_lead_display_follows_contact_changes(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $contact = Contact::factory()->forDealer($dealer)->create([
            'first_name' => 'Original',
            'last_name' => 'Name',
            'email' => 'shared@example.ie',
        ]);
        $lead = Lead::factory()->forDealer($dealer)->create([
            'first_name' => 'Lead',
            'last_name' => 'Snapshot',
            'email' => 'SHARED@example.ie',
        ]);

        $this->actingAs($user)->patch(route('app.leads.convert', $lead));
        $this->assertDatabaseCount('contacts', 1);
        $this->assertSame($contact->id, $lead->refresh()->customer_id);

        $contact->update(['first_name' => 'Updated']);

        $this->actingAs($user)
            ->get(route('app.leads.show', $lead))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('lead.first_name', 'Updated')
                ->where('lead.display_name', 'Updated Name'));
    }

    public function test_duplicate_lookup_returns_same_dealer_contacts_and_open_leads_only(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $contact = Contact::factory()->forDealer($dealer)->create(['email' => 'match@example.ie']);
        Contact::factory()->forDealer($otherDealer)->create(['email' => 'match@example.ie']);
        $openLead = Lead::factory()->forDealer($dealer)->create(['email' => 'match@example.ie']);
        Lead::factory()->forDealer($dealer)->create(['email' => 'match@example.ie', 'status' => 'closed']);

        $this->actingAs($user)
            ->getJson(route('app.leads.contact-matches', ['email' => ' MATCH@example.ie ']))
            ->assertOk()
            ->assertJsonCount(1, 'contacts')
            ->assertJsonPath('contacts.0.id', $contact->id)
            ->assertJsonCount(1, 'open_leads')
            ->assertJsonPath('open_leads.0.id', $openLead->id);

        $this->actingAs($user)
            ->getJson(route('app.leads.contact-matches', [
                'email' => 'match@example.ie',
                'lead' => $openLead->id,
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'open_leads');
    }

    public function test_vehicle_view_history_allows_repeated_entries_and_stays_dealer_scoped(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $lead = Lead::factory()->forDealer($dealer)->create();
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => '261-D-1234',
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'trim' => 'Luna',
            'status' => 'stock',
        ]);
        $otherVehicle = Vehicle::query()->create([
            'dealer_id' => $otherDealer->id,
            'registration' => '261-G-9999',
            'make_name' => 'Ford',
            'model_name' => 'Focus',
            'trim' => '',
            'status' => 'stock',
        ]);

        $this->actingAs($user)->post(route('app.leads.vehicles.store', $lead), ['vehicle_id' => $vehicle->id]);
        $this->actingAs($user)->post(route('app.leads.vehicles.store', $lead), ['vehicle_id' => $vehicle->id]);

        $this->assertDatabaseCount('lead_vehicles', 2);
        $this->assertSame(2, LeadVehicle::query()->where('vehicle_id', $vehicle->id)->count());

        $this->actingAs($user)
            ->post(route('app.leads.vehicles.store', $lead), ['vehicle_id' => $otherVehicle->id])
            ->assertNotFound();
    }

    public function test_lead_notes_use_the_polymorphic_relation_and_terminal_leads_are_read_only(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $lead = Lead::factory()->forDealer($dealer)->create();

        $this->actingAs($user)
            ->post(route('app.leads.notes.store', $lead), ['content' => 'Customer prefers an automatic.'])
            ->assertRedirectToRoute('app.leads.show', $lead);

        $note = Note::query()->sole();
        $this->assertSame('lead', $note->notable_type);
        $this->assertSame($lead->id, $note->notable_id);
        $this->assertSame($user->id, $note->author_user_id);

        $lead->update(['status' => 'closed', 'closed_at' => now()]);

        $this->actingAs($user)
            ->post(route('app.leads.notes.store', $lead), ['content' => 'Late note'])
            ->assertForbidden();
    }

    public function test_authorized_user_can_upload_download_and_remove_multiple_lead_documents(): void
    {
        Storage::fake('local');
        Storage::fake('legacy_uploads');
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $lead = Lead::factory()->forDealer($dealer)->create();

        $this->actingAs($user)
            ->post(route('app.leads.documents.store', $lead), [
                'documents' => [
                    UploadedFile::fake()->create('licence.pdf', 120, 'application/pdf'),
                    UploadedFile::fake()->image('vehicle.jpg'),
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('lead_documents', 2);
        $document = LeadDocument::query()->where('name', 'licence.pdf')->sole();
        Storage::disk('local')->assertExists($document->file);

        $this->actingAs($user)
            ->get(route('app.leads.documents.download', [$lead, $document]))
            ->assertDownload('licence.pdf');

        $this->actingAs($user)
            ->delete(route('app.leads.documents.destroy', [$lead, $document]))
            ->assertRedirect();

        $this->assertDatabaseMissing('lead_documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing($document->file);
    }

    public function test_lead_documents_are_tenant_scoped_and_legacy_files_are_downloadable(): void
    {
        Storage::fake('legacy_uploads');
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $otherLead = Lead::factory()->forDealer($otherDealer)->create();
        $document = $otherLead->leadDocuments()->create([
            'dealer_id' => $otherDealer->id,
            'name' => 'legacy-file',
            'file' => 'legacy.pdf',
        ]);
        $legacyPath = "sys_dealers/{$otherDealer->id}/leads/{$otherLead->id}/legacy.pdf";
        Storage::disk('legacy_uploads')->put($legacyPath, 'legacy');

        $this->actingAs($user)
            ->get(route('app.leads.documents.download', [$otherLead, $document]))
            ->assertNotFound();

        $owner = $this->dealerUser($otherDealer, 'sales manager');
        $this->actingAs($owner)
            ->get(route('app.leads.documents.download', [$otherLead, $document]))
            ->assertDownload('legacy-file.pdf');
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
            'contact_id' => null,
            'first_name' => 'Aoife',
            'last_name' => 'Murphy',
            'email' => 'aoife@example.ie',
            'mobile_number' => '087 555 0101',
            'phone_number' => '071 555 0101',
            'salesperson_id' => null,
            'source' => 'website',
            'address' => [
                'line_1' => '1 Main Street',
                'line_2' => '',
                'town' => 'Sligo',
                'county' => 'Sligo',
                'postcode' => 'F91 TEST',
                'country' => 'Ireland',
            ],
        ], $overrides);
    }
}
