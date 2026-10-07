<?php

namespace Tests\Feature;

use App\Integrations\Gowan\GowanCsv;
use App\Integrations\Gowan\GowanDelivery;
use App\Jobs\GenerateGowanExport;
use App\Models\BreakPeriod;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\GowanExport;
use App\Models\GowanSetting;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\ScheduleTimeLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class GowanExportTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        (require database_path('migrations/2026_10_06_400000_add_dealer_api_and_gowan_exports.php'))->up();
        Schema::table('job_cards', function (Blueprint $t): void {
            $t->unsignedBigInteger('financial_document_id')->nullable();
            $t->string('xero_id')->nullable();
            $t->string('vehicle_make')->nullable();
            $t->string('vehicle_model')->nullable();
            $t->string('vehicle_vin')->nullable();
        });
        Schema::create('job_cards_extras', function (Blueprint $t): void {
            $t->unsignedBigInteger('id')->primary();
            $t->string('odometer')->nullable();
            $t->dateTime('next_service')->nullable();
        });
        Schema::create('job_card_work_categories', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->unsignedBigInteger('dealer_id')->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $t): void {
            $t->string('description')->nullable();
        });
        Schema::create('schedule_time_logs', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('job_card_id');
            $t->dateTime('start');
            $t->dateTime('end')->nullable();
        });
        Storage::fake('local');
        Storage::fake('gowan');
        Queue::fake();
    }

    public function test_customer_csv_uses_legacy_77_columns_explicit_consents_and_dealer_scope(): void
    {
        $dealer = Dealer::factory()->create();
        $contact = Contact::query()->create(['dealer_id' => $dealer->id, 'first_name' => '=HYPERLINK("evil")', 'last_name' => 'Customer',
            'email' => 'test@example.test', 'phone_number' => '', 'gdpr' => ['email' => 'yes', 'sms' => 'no'],
            'comms' => ['dealer marketing' => 'yes', 'dealer service' => 'no']]);
        $this->job($dealer, ['contact_id' => $contact->id]);
        $this->job(Dealer::factory()->create(), ['contact_id' => $contact->id]);
        $export = $this->export($dealer, 'customers');
        $rows = iterator_to_array(app(GowanCsv::class)->rows($export));
        $this->assertCount(2, $rows);
        $this->assertCount(77, $rows[0]);
        $this->assertCount(77, $rows[1]);
        $data = array_combine($rows[0], $rows[1]);
        $this->assertSame('Y', $data['DealerMKEmail']);
        $this->assertSame('N', $data['DealerMKSMS']);
        $this->assertSame('N', $data['DealerServiceEmail']);
        $this->assertSame('N', $data['DoNotContact']);
        $this->assertStringStartsWith("'=", $data['FName']);
    }

    public function test_parts_and_labour_use_posted_financial_snapshots_and_require_xero_link(): void
    {
        $dealer = Dealer::factory()->create();
        $job = $this->job($dealer);
        $document = FinancialDocument::query()->create(['dealer_id' => $dealer->id, 'family' => 'invoice', 'direction' => 'receivable',
            'document_type' => 'invoice', 'number' => 123, 'document_date' => '2026-10-05', 'counterparty_name_snapshot' => 'Customer',
            'currency' => 'EUR', 'net_total' => 200, 'vat_total' => 46, 'gross_total' => 246,
            'source_type' => 'job_card', 'source_id' => $job->id, 'xero_id' => 'remote', 'xero_sync_status' => 'synced']);
        $job->update(['financial_document_id' => $document->id]);
        foreach (['part', 'cost'] as $type) {
            $document->lines()->create(['source_line_type' => 'job_card_line', 'source_line_id' => $type === 'part' ? 1 : 2,
                'catalogue_item_type' => $type, 'code_snapshot' => 'CODE', 'description_snapshot' => 'Original',
                'quantity' => 2, 'unit_amount_net' => 50, 'discount_amount' => 10, 'vat_rate' => 23, 'net_amount' => 90, 'vat_amount' => 20.7, 'gross_amount' => 110.7, 'xero_code_snapshot' => '205']);
        }
        $this->job($dealer);
        foreach (['parts' => 25, 'labour' => 21] as $dataset => $columns) {
            $rows = iterator_to_array(app(GowanCsv::class)->rows($this->export($dealer, $dataset)));
            $this->assertCount(2, $rows);
            $this->assertCount($columns, $rows[1]);
            $data = array_combine($rows[0], $rows[1]);
            $this->assertSame('90.00', $data['Total Invoice Price']);
            $this->assertSame('123', $data['Invoice number']);
            if ($dataset === 'parts') {
                $this->assertSame('Original', $data['Part Description']);
                $this->assertSame('10.00', $data['% Discount Applied']);
            } else {
                $this->assertSame('2.000', $data['Hours Sold']);
            }
        }
    }

    public function test_time_uses_recorded_technician_local_time_breaks_and_skips_open_or_foreign_logs(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->create(['dealer_id' => $dealer->id, 'name' => 'Actual technician']);
        $job = $this->job($dealer, ['xero_id' => 'INV-1']);
        ScheduleTimeLog::query()->create(['job_card_id' => $job->id, 'user_id' => $user->id, 'start' => '2026-10-05 08:00:00', 'end' => '2026-10-05 09:30:00']);
        ScheduleTimeLog::query()->create(['job_card_id' => $job->id, 'user_id' => $user->id, 'start' => '2026-10-05 10:00:00']);
        ScheduleTimeLog::query()->create(['job_card_id' => $this->job(Dealer::factory()->create(), ['xero_id' => 'INV-2'])->id, 'user_id' => $user->id, 'start' => '2026-10-05 08:00:00', 'end' => '2026-10-05 09:30:00']);
        BreakPeriod::query()->create(['dealer_id' => $dealer->id, 'day' => 1, 'start_time' => '12:00', 'end_time' => '12:30']);
        $rows = iterator_to_array(app(GowanCsv::class)->rows($this->export($dealer, 'time')));
        $this->assertCount(2, $rows);
        $this->assertCount(19, $rows[1]);
        $data = array_combine($rows[0], $rows[1]);
        $this->assertSame('Actual technician', $data['TechnicianName']);
        $this->assertSame('09:00:00', $data['TimeOn']);
        $this->assertSame('1.50', $data['Prod']);
        $this->assertSame('0.50', $data['DailyBreakHours']);
    }

    public function test_artifact_generation_and_sftp_delivery_are_private_and_idempotent(): void
    {
        $dealer = Dealer::factory()->create();
        $export = $this->export($dealer, 'customers');
        $job = new GenerateGowanExport($export->id);
        $job->handle(app(GowanCsv::class), app(GowanDelivery::class));
        $export->refresh();
        $this->assertSame('ready', $export->status);
        Storage::disk('local')->assertExists($export->path);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($export->path)), $export->sha256);
        $job->handle(app(GowanCsv::class), app(GowanDelivery::class));
        $this->assertSame($export->sha256, $export->fresh()->sha256);
        GowanSetting::query()->create(['dealer_id' => $dealer->id, 'dealer_code' => 'EGAN', 'dealer_name' => 'Dealer', 'enabled' => true, 'sftp_enabled' => true]);
        config(['filesystems.disks.gowan.host' => 'server', 'filesystems.disks.gowan.username' => 'test', 'filesystems.disks.gowan.password' => 'test', 'filesystems.disks.gowan.hostFingerprint' => 'fingerprint']);
        app(GowanDelivery::class)->send($export);
        $this->assertSame('sent', $export->refresh()->delivery_status);
        app(GowanDelivery::class)->send($export);
        $this->assertCount(1, Storage::disk('gowan')->allFiles());
    }

    public function test_scheduling_is_opt_in_and_duplicate_run_does_not_queue_twice(): void
    {
        $dealer = Dealer::factory()->create(['status' => 'active']);
        GowanSetting::query()->create(['dealer_id' => $dealer->id, 'dealer_code' => 'EGAN', 'dealer_name' => 'Dealer', 'enabled' => true, 'scheduled' => true]);
        $this->artisan('gowan:schedule', ['--date' => '2026-10-04'])->assertSuccessful();
        $this->artisan('gowan:schedule', ['--date' => '2026-10-04'])->assertSuccessful();
        $this->assertDatabaseCount('gowan_exports', 4);
        Queue::assertPushed(GenerateGowanExport::class, 4);
    }

    public function test_foreign_export_download_and_operational_settings_access_are_denied(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->create(['dealer_id' => $dealer->id, 'type' => 'super admin', 'permissions' => 'super admin', 'status' => 'active']);
        $foreign = $this->export(Dealer::factory()->create(), 'customers');
        $this->actingAs($user)->get(route('app.integrations.gowan.download', $foreign->id))->assertNotFound();
        $user->update(['type' => 'technician', 'permissions' => 'technician']);
        $this->get(route('app.integrations.gowan.index'))->assertForbidden();
    }

    public function test_corrupt_foreign_financial_and_supplier_links_do_not_leak_related_data(): void
    {
        $dealer = Dealer::factory()->create();
        $foreign = Dealer::factory()->create();
        $job = $this->job($dealer, ['xero_id' => 'INV-LOCAL']);
        $document = FinancialDocument::query()->create(['dealer_id' => $foreign->id, 'family' => 'invoice', 'direction' => 'receivable',
            'document_type' => 'invoice', 'number' => 12, 'document_date' => '2026-10-05', 'counterparty_name_snapshot' => 'Foreign',
            'currency' => 'EUR', 'net_total' => 50, 'vat_total' => 0, 'gross_total' => 50, 'source_type' => 'job_card', 'source_id' => 999]);
        $document->lines()->create(['source_line_type' => 'job_card_line', 'source_line_id' => 999, 'catalogue_item_type' => 'part',
            'description_snapshot' => 'FOREIGN SECRET', 'quantity' => 1, 'unit_amount_net' => 50, 'discount_amount' => 0,
            'vat_rate' => 0, 'net_amount' => 50, 'vat_amount' => 0, 'gross_amount' => 50]);
        $job->update(['financial_document_id' => $document->id]);
        $supplier = Contact::query()->create(['dealer_id' => $foreign->id, 'first_name' => 'FOREIGN', 'last_name' => 'SUPPLIER', 'email' => '', 'phone_number' => '']);
        $part = Part::query()->create(['dealer_id' => $dealer->id, 'code' => 'P1', 'name' => 'Local part', 'last_supplier_id' => $supplier->id]);
        $sale = PartSale::query()->create(['dealer_id' => $dealer->id, 'added_by' => 'Test', 'customer_name_snapshot' => 'Local',
            'document_type' => 'invoice', 'status' => 'posted', 'document_date' => '2026-10-05', 'xero_id' => 'INV-2']);
        $sale->lines()->create(['part_id' => $part->id, 'quantity' => 1, 'unit_price_net' => 10, 'unit_price_after_discount_net' => 10,
            'part_code_snapshot' => 'P1', 'description_snapshot' => 'Local part', 'net_amount' => 10, 'gross_amount' => 10]);
        $rows = iterator_to_array(app(GowanCsv::class)->rows($this->export($dealer, 'parts')));
        $this->assertCount(2, $rows);
        $this->assertStringNotContainsString('FOREIGN', json_encode($rows));
        $this->assertSame('', array_combine($rows[0], $rows[1])['Last Supplier']);
    }

    private function job(Dealer $dealer, array $extra = []): JobCard
    {
        return JobCard::query()->create($extra + ['dealer_id' => $dealer->id, 'date' => '2026-10-05 10:00:00', 'status' => 'closed', 'number' => 1, 'registration' => '261D1']);
    }

    private function export(Dealer $dealer, string $dataset): GowanExport
    {
        return GowanExport::query()->create(['dealer_id' => $dealer->id, 'request_uuid' => Str::uuid(), 'dataset' => $dataset,
            'from_date' => '2026-10-05', 'to_date' => '2026-10-05', 'settings_snapshot' => ['dealer_code' => 'EGAN', 'dealer_name' => 'Dealer'], 'status' => 'queued']);
    }
}
