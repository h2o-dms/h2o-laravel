<?php

namespace Tests\Feature;

use App\Communications\ConversationManager;
use App\Contacts\MergeContacts;
use App\Events\ConversationRead;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Dealer;
use App\Models\Sale;
use App\Models\SaleExtra;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Reports\ReportRowSort;
use App\Sales\SalePaymentSummary;
use App\Vehicles\VehicleFinancialData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class LegacyOctoberSyncTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    public function test_read_receipts_are_broadcast_only_to_conversation_members(): void
    {
        Event::fake();
        $dealer = Dealer::factory()->create();
        $author = User::factory()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'permissions' => 'sales manager']);
        $reader = User::factory()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'permissions' => 'sales manager']);
        $conversation = app(ConversationManager::class)->create($author, 'direct', [$reader->id], null);
        $this->actingAs($reader)->patch('/app/chat/conversations/'.$conversation->id.'/read')->assertOk();
        Event::assertDispatched(ConversationRead::class, function ($event) use ($reader, $conversation): bool {
            self::assertCount(2, $event->broadcastOn());
            self::assertSame($reader->id, $event->broadcastWith()['user_id']);
            self::assertNotNull($event->broadcastWith()['read_at']);

            return $event->conversation->id === $conversation->id;
        });
        $outsider = User::factory()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'permissions' => 'sales manager']);
        $this->actingAs($outsider)->patch('/app/chat/conversations/'.$conversation->id.'/read')->assertForbidden();
    }

    public function test_vehicle_cost_totals_exclude_internal_warranty_without_removing_the_cost(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'TEST123', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'purchase_price' => 1230, 'vat' => 230]);
        DB::table('applied_costs')->insert([
            ['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'amount' => 100, 'vat' => 23, 'gross_amount' => 123, 'status' => 'active', 'is_internal_warranty_snapshot' => true],
            ['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'amount' => 200, 'vat' => 46, 'gross_amount' => 246, 'status' => 'active', 'is_internal_warranty_snapshot' => false],
        ]);
        $vehicle->load('appliedCosts');
        $result = VehicleFinancialData::purchase($vehicle);
        self::assertSame(1200.0, $result['cost_excluding_taxes']);
        self::assertSame(1476.0, $result['cost_including_taxes']);
        self::assertCount(2, $vehicle->appliedCosts);
    }

    public function test_calculated_report_sorting_is_numeric_stable_and_cleans_up_its_file(): void
    {
        $before = glob(storage_path('framework/cache/report-sort-*')) ?: [];
        $rows = [['total' => 10], ['total' => null], ['total' => 2], ['total' => -1]];
        self::assertSame([-1, 2, 10, null], ReportRowSort::rows($rows, ['key' => 'total', 'type' => 'money'], 'asc')->pluck('total')->all());
        self::assertSame([10, 2, -1, null], ReportRowSort::rows($rows, ['key' => 'total', 'type' => 'money'], 'desc')->pluck('total')->all());
        self::assertSame($before, glob(storage_path('framework/cache/report-sort-*')) ?: []);
    }

    public function test_model_names_match_punctuation_and_the_longest_catalogue_prefix(): void
    {
        $model = VehicleModel::query()->create(['make' => 'Mercedes-Benz', 'name' => 'C Class']);
        self::assertSame($model->id, VehicleModel::matchNames('MERCEDES BENZ', 'C-Class Sport')?->id);
        self::assertNull(VehicleModel::matchNames('Toyota', 'C Class'));
    }

    public function test_contact_merge_updates_only_the_dealers_contact_chat_tags(): void
    {
        Event::fake();
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'permissions' => 'sales manager']);
        $source = Contact::factory()->forDealer($dealer)->create(['status' => 'active']);
        $target = Contact::factory()->forDealer($dealer)->create(['status' => 'active']);
        $this->actingAs($actor);
        $message = app(ConversationManager::class)->sendSystem($actor, json_encode(['type' => 'contact', 'id' => $source->id, 'name' => 'Old name']));
        $other = User::factory()->create(['dealer_id' => Dealer::factory()->create()->id]);
        $foreign = app(ConversationManager::class)->sendSystem($other, $message->content);
        app(MergeContacts::class)->handle($source->id, $target->id, $actor);
        self::assertSame($target->id, json_decode($message->fresh()->content, true)['id']);
        self::assertSame($source->id, json_decode($foreign->fresh()->content, true)['id']);
    }

    public function test_invoice_payment_summary_counts_each_receipt_once_and_ignores_quote_requests(): void
    {
        $dealer = Dealer::factory()->create();
        $contact = Contact::factory()->forDealer($dealer)->create();
        $sale = Sale::query()->create(['dealer_id' => $dealer->id, 'customer_id' => $contact->id, 'vehicle_id' => 0, 'date' => '2026-10-01', 'status' => 'sold']);
        $receipt = ContactDeposit::query()->create(['dealer_id' => $dealer->id, 'contact_id' => $contact->id,
            'sale_id' => $sale->id, 'user_id' => 0, 'user_name' => 'Tester', 'cost_code' => '610', 'amount' => '1000.00', 'status' => 'active', 'created' => '2026-10-15']);
        SaleExtra::query()->create(['id' => $sale->id, 'deposit_payments' => [
            ['deposit_id' => $receipt->id, 'payment' => '1000.00', 'date' => '2026-10-15'],
            ['payment' => '250.00', 'date' => '2026-10-16'],
            ['amount' => '9000.00', 'source' => 'quote', 'received' => false],
        ]]);
        $summary = SalePaymentSummary::forSale($sale, '1250.00');
        self::assertTrue($summary['paid_in_full']);
        self::assertSame('1250.00', $summary['payments_total']);
        self::assertSame('2026-10-16', $summary['last_payment_date']);
        self::assertFalse(SalePaymentSummary::forSale($sale, '1250.01')['paid_in_full']);
    }
}
