<?php

namespace Tests\Feature;

use App\Admin\DealerUserActivity;
use App\Http\Middleware\RecordDealerRequestErrors;
use App\Models\AppliedCost;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Part;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class DealerUserActivityTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        Http::preventStrayRequests();
        Mail::fake();
        $this->withoutMiddleware(PreventRequestForgery::class);
        (require database_path('migrations/2026_10_12_120000_create_dealer_record_creators.php'))->up();
        foreach (['vehicles', 'job_cards', 'parts', 'costs', 'applied_costs', 'contacts', 'leads', 'quotes', 'sales', 'parts_sales', 'parts_purchases', 'financial_documents', 'sales_extras', 'error_logs'] as $name) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                $table->integer('dealer_id')->nullable();
                if ($name === 'costs') {
                    $table->boolean('is_internal_warranty')->default(false);
                }
                if ($name === 'applied_costs') {
                    $table->boolean('is_internal_warranty_snapshot')->default(false);
                }
                if ($name === 'leads') {
                    $table->integer('pipeline_id')->nullable();
                    $table->integer('pipeline_order')->default(0);
                }
                foreach (['created_date', 'created_at', 'updated_at', 'date_applied', 'date', 'document_date'] as $column) {
                    $table->dateTime($column)->nullable();
                }
                foreach (['added_by', 'created_by', 'applied_by', 'recorded_by', 'status', 'document_type', 'type', 'name', 'code', 'subsection', 'uri', 'user_name', 'public_id', 'section', 'method', 'message', 'public_message'] as $column) {
                    $table->string($column)->nullable();
                }
                foreach (['created_by_user_id', 'posted_by_user_id', 'financial_document_id', 'user_id'] as $column) {
                    $table->integer($column)->nullable();
                }
            });
        }
    }

    public function test_counts_resolve_legacy_authors_and_exact_ids_without_cross_dealer_or_ambiguous_matches(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $alice = User::factory()->create(['dealer_id' => $dealer->id, 'name' => 'Alice', 'status' => 'archived']);
        $bob = User::factory()->create(['dealer_id' => $dealer->id, 'name' => 'Bob']);
        User::factory()->count(2)->create(['dealer_id' => $dealer->id, 'name' => 'Duplicate']);
        $foreign = User::factory()->create(['dealer_id' => $other->id, 'name' => 'Alice']);
        foreach ([['Alice', '2026-07-01 00:00:00'], ['Duplicate', '2026-07-15 12:00:00'], [(string) $bob->id, '2026-07-31 22:59:59'], ['Automations', '2026-07-20'], ['Alice', '2026-07-31 23:00:00']] as [$name, $date]) {
            $this->record('job_cards', $dealer, ['created_by' => $name, 'created_date' => $date]);
        }
        $this->record('job_cards', $other, ['created_by' => 'Alice', 'created_date' => '2026-07-05']);
        $vehicle = $this->record('vehicles', $dealer, ['added_by' => 'Duplicate', 'created_date' => '2026-07-01']);
        DB::table('dealer_record_creators')->insert(['module' => 'vehicles', 'record_id' => $vehicle, 'dealer_id' => $dealer->id, 'user_id' => $alice->id, 'created_at' => '2026-07-01']);
        $this->record('applied_costs', $dealer, ['created_by_user_id' => $foreign->id, 'applied_by' => 'Alice', 'date_applied' => '2026-07-05']);
        $this->record('contacts', $dealer, ['created_date' => '2026-07-03']);
        $this->record('leads', $dealer, ['created_date' => '2026-07-03']);
        $this->record('quotes', $dealer, ['created_by_user_id' => $bob->id, 'created_at' => '2026-07-03']);
        $this->record('parts', $dealer, ['created_at' => null]);
        $this->record('costs', $dealer, []);
        $this->record('costs', $dealer, ['created_at' => '2026-07-05']);

        $data = app(DealerUserActivity::class)->build($dealer, '2026-07-01', '2026-07-31', null);
        $rows = collect($data['rows'])->keyBy('id');
        $this->assertSame(1, $rows[$alice->id]['counts']['job_cards']);
        $this->assertSame(1, $rows[$alice->id]['counts']['vehicles']);
        $this->assertSame(1, $rows[$bob->id]['counts']['job_cards']);
        $this->assertSame(2, $rows[0]['counts']['job_cards']);
        $this->assertSame(1, $rows[0]['counts']['applied_costs']);
        $this->assertSame(1, $rows[0]['counts']['contacts']);
        $this->assertSame(1, $rows[0]['counts']['leads']);
        $this->assertSame(1, $rows[$bob->id]['counts']['quotes']);
        $this->assertSame(4, $data['totals']['job_cards']);
        $this->assertSame(0, $data['totals']['parts']);
        $this->assertSame(1, $data['totals']['costs']);
        $this->assertSame(1, $rows[0]['counts']['costs']);
        $this->assertCount(5, $data['rows']);
    }

    public function test_invoice_counts_use_the_issuer_and_exclude_quotes_credits_and_bookings(): void
    {
        $dealer = Dealer::factory()->create();
        $alice = User::factory()->create(['dealer_id' => $dealer->id, 'name' => 'Alice']);
        $bob = User::factory()->create(['dealer_id' => $dealer->id, 'name' => 'Bob']);
        $document = $this->record('financial_documents', $dealer, ['posted_by_user_id' => $bob->id]);
        $sale = $this->record('sales', $dealer, ['status' => 'sold', 'date' => '2026-07-15', 'financial_document_id' => $document]);
        DB::table('sales_extras')->insert(['id' => $sale, 'recorded_by' => 'Alice']);
        $legacy = $this->record('sales', $dealer, ['status' => 'sold', 'date' => '2026-07-15']);
        DB::table('sales_extras')->insert(['id' => $legacy, 'recorded_by' => 'Alice']);
        $this->record('sales', $dealer, ['status' => 'booked', 'date' => '2026-07-15']);
        $this->record('sales', $dealer, ['status' => 'cancelled', 'date' => '2026-07-15']);
        foreach (['invoice', 'quote', 'credit_note'] as $type) {
            $this->record('parts_sales', $dealer, ['status' => 'posted', 'document_type' => $type, 'document_date' => '2026-07-31', 'posted_by_user_id' => $alice->id, 'added_by' => 'Bob']);
            $this->record('parts_purchases', $dealer, ['status' => 'posted', 'type' => $type, 'document_date' => '2026-07-31', 'added_by' => 'Bob']);
        }
        $data = app(DealerUserActivity::class)->build($dealer, '2026-07-01', '2026-07-31', null);
        $rows = collect($data['rows'])->keyBy('id');
        $this->assertSame(2, $data['totals']['vehicle_invoices']);
        $this->assertSame(1, $rows[$alice->id]['counts']['vehicle_invoices']);
        $this->assertSame(1, $rows[$bob->id]['counts']['vehicle_invoices']);
        $this->assertSame(1, $rows[$alice->id]['counts']['part_sales']);
        $this->assertSame(1, $rows[$bob->id]['counts']['part_purchases']);
        $filtered = app(DealerUserActivity::class)->build($dealer, '2026-07-01', '2026-07-31', $bob->id);
        $this->assertCount(1, $filtered['rows']);
        $this->assertSame(1, $filtered['totals']['vehicle_invoices']);
    }

    public function test_creation_is_attributed_once_by_id_and_rollback_does_not_count(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-15 12:00:00', 'UTC'));
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->create(['dealer_id' => $dealer->id]);
        Route::middleware(['web', 'auth', 'dealer.context'])->get('/app/activity-test/create', function () {
            $part = Part::query()->create(['dealer_id' => auth()->user()->dealer_id, 'name' => 'Part', 'code' => 'TEST']);
            $part->update(['name' => 'Updated part']);
            JobCard::query()->create(['dealer_id' => auth()->user()->dealer_id, 'created_by' => 'Automation: Stock check', 'created_date' => now('UTC')]);
            foreach ([Vehicle::class, JobCard::class, Cost::class, AppliedCost::class, Contact::class, Lead::class, Quote::class] as $model) {
                $model::query()->create(['dealer_id' => auth()->user()->dealer_id, 'name' => 'Created record']);
            }

            return response()->json(['id' => $part->id]);
        });
        Route::middleware(['web', 'auth', 'dealer.context'])->post('/app/activity-test/rollback', function () {
            DB::transaction(function (): void {
                Part::query()->create(['dealer_id' => auth()->user()->dealer_id, 'name' => 'Rolled back part']);
                throw ValidationException::withMessages(['part' => 'Invalid part']);
            });
        });
        $this->actingAs($actor)->get('/app/activity-test/create')->assertOk();
        $this->assertDatabaseCount('dealer_record_creators', 8);
        $actor->update(['name' => 'Renamed user']);
        $data = app(DealerUserActivity::class)->build($dealer, '2026-07-01', '2026-07-31', $actor->id);
        $this->assertSame(1, $data['totals']['parts']);
        foreach (['vehicles', 'job_cards', 'costs', 'applied_costs', 'contacts', 'leads', 'quotes'] as $metric) {
            $this->assertSame(1, $data['totals'][$metric]);
        }
        $this->post('/app/activity-test/rollback')->assertRedirect();
        $this->assertDatabaseCount('dealer_record_creators', 8);
        $this->assertDatabaseCount('parts', 1);
        $this->assertDatabaseHas('error_logs', ['code' => '422', 'user_id' => $actor->id]);
        Part::query()->create(['dealer_id' => $dealer->id, 'name' => 'Imported']);
        $this->assertDatabaseCount('dealer_record_creators', 8);
    }

    public function test_errors_are_counted_once_per_request_and_do_not_store_sensitive_payloads(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->create(['dealer_id' => $dealer->id]);
        $request = Request::create('/app/test?token=secret', 'POST', ['password' => 'secret', 'email' => 'private@example.com']);
        $request->setUserResolver(fn () => $actor);
        $middleware = app(RecordDealerRequestErrors::class);
        foreach ([ValidationException::withMessages(['password' => 'secret']), new RuntimeException('private@example.com'), new AuthorizationException('secret'), new ModelNotFoundException] as $exception) {
            try {
                $middleware->handle($request, fn () => throw $exception);
                $this->fail('Expected original exception.');
            } catch (\Throwable $caught) {
                $this->assertSame($exception, $caught);
            }
        }
        $middleware->handle($request, fn () => response('', 422));
        $middleware->handle($request, fn () => response('', 200));
        $this->assertDatabaseCount('error_logs', 5);
        $this->assertStringNotContainsString('secret', json_encode(DB::table('error_logs')->get()));
        $this->assertStringNotContainsString('private@example.com', json_encode(DB::table('error_logs')->get()));
        $date = now('Europe/Dublin')->toDateString();
        $data = app(DealerUserActivity::class)->build($dealer, $date, $date, $actor->id);
        $this->assertSame(2, $data['totals']['validation_errors']);
        $this->assertSame(1, $data['totals']['system_errors']);
        $this->assertSame(2, $data['totals']['request_errors']);
        $this->assertCount(5, $data['recent_errors']);
    }

    public function test_backoffice_permissions_period_validation_and_tenant_filter_are_enforced(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $foreign = User::factory()->create(['dealer_id' => $other->id]);
        $admin = User::factory()->create(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => ['dealers.view']]);
        $url = route('admin.dealers.activity', $dealer);
        $this->actingAs($admin, 'admin')->get($url.'?from=2026-07-01&to=2026-07-31')
            ->assertOk()->assertInertia(fn (Assert $page): Assert => $page->component('Admin/Dealers/Activity')
            ->where('dealer.id', $dealer->id)->where('can_manage', false)->has('activity.metrics', 14));
        $this->get($url.'?from=2026-07-31&to=2026-07-01')->assertSessionHasErrors('to');
        $this->get($url.'?from=2026-07-01&to=2026-07-31&user_id='.$foreign->id)->assertNotFound();
        $admin->update(['admin_permissions' => ['plans.view']]);
        $this->get($url)->assertForbidden();
    }

    private function record(string $table, Dealer $dealer, array $data): int
    {
        return DB::table($table)->insertGetId(['dealer_id' => $dealer->id, ...$data]);
    }
}
