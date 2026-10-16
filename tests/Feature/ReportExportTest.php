<?php

namespace Tests\Feature;

use App\Jobs\GenerateReportExport;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Report;
use App\Models\ReportExport;
use App\Models\User;
use App\Reports\ReportCsv;
use App\Reports\ReportRunner;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        Queue::fake();
        Storage::fake('local');
    }

    public function test_csv_is_queued_then_downloadable_and_survives_a_page_reload(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $this->contact($dealer, 'Ava', '2026-07-10');
        $this->contact($dealer, 'Outside', '2026-08-01');
        $response = $this->actingAs($user)->postJson(route('app.reports.exports.store', $report), ['from' => '2026-07-01', 'to' => '2026-07-31'])
            ->assertAccepted()->assertJsonPath('status', 'queued')->assertJsonPath('download_url', null);
        $export = ReportExport::query()->findOrFail($response->json('id'));
        Queue::assertPushed(GenerateReportExport::class, fn ($job) => $job->exportId === $export->id && $job->connection === 'reports' && $job->queue === 'reports');
        $this->get(route('app.report-exports.download', $export))->assertNotFound();
        $this->app->call([new GenerateReportExport($export->id), 'handle']);
        $export->refresh();
        self::assertSame('ready', $export->status);
        self::assertSame(1, $export->processed_rows);
        Storage::disk('local')->assertExists($export->path);
        $this->getJson(route('app.report-exports.show', $export))->assertOk()->assertJsonPath('status', 'ready')->assertJsonMissingPath('path')->assertJsonMissingPath('definition');
        $download = $this->get(route('app.report-exports.download', $export))->assertOk();
        self::assertStringStartsWith("\xEF\xBB\xBF", $download->streamedContent());
        self::assertStringContainsString('Ava', $download->streamedContent());
        self::assertStringContainsString('10/07/2026', $download->streamedContent());
        self::assertStringNotContainsString('Outside', $download->streamedContent());
        self::assertStringContainsString('private', $download->headers->get('Cache-Control'));
        $this->get(route('app.reports.show', ['report' => $report->id, 'from' => '2026-07-01', 'to' => '2026-07-31']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('csv_export.id', $export->id)->where('csv_export.status', 'ready'));
        $finished = $export->finished_at->toIso8601String();
        $this->app->call([new GenerateReportExport($export->id), 'handle']);
        self::assertSame($finished, $export->fresh()->finished_at->toIso8601String());
        (new GenerateReportExport($export->id))->failed(new \RuntimeException('Late callback'));
        self::assertSame('ready', $export->fresh()->status);
        Storage::disk('local')->assertExists($export->path);
    }

    public function test_duplicate_requests_reuse_the_active_export_and_other_requests_wait(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $first = $this->actingAs($user)->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        $export = ReportExport::query()->findOrFail($first->json('id'));
        $definition = array_reverse($export->definition, true);
        $definition['report'] = array_reverse($definition['report'], true);
        $export->update(['definition' => $definition]);
        $second = $this->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        self::assertSame($first->json('id'), $second->json('id'));
        Queue::assertPushed(GenerateReportExport::class, 1);
        self::assertSame(1, ReportExport::query()->count());
        $this->postJson(route('app.reports.exports.store', $report), ['from' => '2026-07-01', 'to' => '2026-07-31'])->assertUnprocessable()->assertJsonValidationErrors('export');
        $this->postJson(route('app.reports.exports.store', $report), ['from' => '2026-07-31', 'to' => '2026-07-01'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $report->update(['fields' => array_reverse($report->fields)]);
        $this->postJson(route('app.reports.exports.store', $report))->assertUnprocessable()->assertJsonValidationErrors('export');
    }

    public function test_exports_are_private_to_the_requester_and_recheck_current_report_access(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $response = $this->actingAs($user)->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        $id = $response->json('id');
        $this->app->call([new GenerateReportExport($id), 'handle']);
        $peer = User::factory()->forDealer($dealer)->create(['type' => 'accounts', 'permissions' => 'accounts']);
        $other = User::factory()->forDealer(Dealer::factory()->create())->create(['type' => 'accounts', 'permissions' => 'accounts']);
        foreach ([$peer, $other] as $actor) {
            $this->actingAs($actor)->getJson(route('app.report-exports.show', $id))->assertNotFound();
            $this->get(route('app.report-exports.download', $id))->assertNotFound();
        }
        $this->actingAs($other)->postJson(route('app.reports.exports.store', $report))->assertNotFound();
        $report->update(['share' => [$peer->id], 'created_by_user_id' => $peer->id]);
        $this->actingAs($user)->getJson(route('app.report-exports.show', $id))->assertForbidden();
        $this->get(route('app.report-exports.download', $id))->assertForbidden();
    }

    public function test_worker_uses_saved_columns_filters_and_period_when_report_changes(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $this->contact($dealer, 'Ava', '2026-07-10');
        $this->contact($dealer, 'Ben', '2026-07-11');
        $report->update(['rules' => [['field' => 'first_name', 'operator' => '=', 'value' => 'Ava']]]);
        $response = $this->actingAs($user)->postJson(route('app.reports.exports.store', $report), ['from' => '2026-07-01', 'to' => '2026-07-31'])->assertAccepted();
        $report->update(['title' => 'Changed', 'fields' => ['last_name'], 'rules' => []]);
        $this->app->call([new GenerateReportExport($response->json('id')), 'handle']);
        $export = ReportExport::query()->findOrFail($response->json('id'));
        self::assertStringStartsWith('customers-', $export->filename);
        $csv = Storage::disk('local')->get($export->path);
        self::assertStringContainsString('First Name', $csv);
        self::assertStringContainsString('Ava', $csv);
        self::assertStringNotContainsString('Ben', $csv);
        self::assertSame(1, $export->processed_rows);
        $this->get(route('app.reports.show', ['report' => $report->id, 'from' => '2026-07-01', 'to' => '2026-07-31']))
            ->assertInertia(fn (Assert $page) => $page->where('csv_export', null));
    }

    public function test_worker_marks_failure_and_removes_partial_file_when_csv_generation_fails(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $response = $this->actingAs($user)->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        $id = $response->json('id');
        $contacts = [];
        for ($index = 0; $index < 1000; $index++) {
            $contacts[] = ['dealer_id' => $dealer->id, 'first_name' => 'Customer'.$index, 'last_name' => 'Test', 'email' => '', 'phone_number' => ''];
        }
        DB::table('contacts')->insert($contacts);
        $interrupted = false;
        DB::listen(function ($query) use ($id, &$interrupted): void {
            if (! $interrupted && str_contains($query->sql, 'from "contacts"')) {
                $interrupted = true;
                ReportExport::query()->whereKey($id)->update(['status' => 'failed', 'error' => 'The export was cancelled.', 'finished_at' => now('UTC')]);
            }
        });
        try {
            $this->runWorker($id);
            self::fail('Generation should fail.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Report export is no longer active.', $exception->getMessage());
        }
        $export = ReportExport::query()->findOrFail($id);
        self::assertSame('failed', $export->status);
        self::assertSame('The export was cancelled.', $export->error);
        Storage::disk('local')->assertMissing($export->path);
        $this->getJson(route('app.report-exports.show', $id))->assertOk()->assertJsonPath('status', 'failed')->assertJsonPath('download_url', null);
        self::assertStringNotContainsString('no longer active', $export->error);
        $this->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        self::assertSame(2, ReportExport::query()->count());
    }

    public function test_worker_rechecks_permissions_before_reading_report_data(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $response = $this->actingAs($user)->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        $user->update(['type' => 'technician', 'permissions' => 'technician']);
        try {
            $this->runWorker($response->json('id'));
            self::fail('A revoked report permission must prevent generation.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('no longer available or permitted', $exception->getMessage());
        }
        $export = ReportExport::query()->findOrFail($response->json('id'));
        self::assertSame('failed', $export->status);
        self::assertNull($export->path);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_omitted_date_overrides_do_not_add_a_hidden_export_filter(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $this->contact($dealer, 'Historical', '2024-01-01');
        $this->contact($dealer, 'Recent', '2026-07-01');
        $response = $this->actingAs($user)->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        $this->app->call([new GenerateReportExport($response->json('id')), 'handle']);
        $export = ReportExport::query()->findOrFail($response->json('id'));
        self::assertSame(2, $export->processed_rows);
        self::assertSame(app(ReportRunner::class)->run($report)['rows']->total(), $export->processed_rows);
        self::assertStringContainsString('Historical', Storage::disk('local')->get($export->path));
    }

    public function test_stalled_and_expired_exports_are_recoverable_and_pruned_with_their_files(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $response = $this->actingAs($user)->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        $export = ReportExport::query()->findOrFail($response->json('id'));
        $partialPath = 'report-exports/'.$dealer->id.'/'.$export->id.'.csv';
        Storage::disk('local')->put($partialPath, 'partial');
        $export->update(['status' => 'processing', 'path' => $partialPath, 'started_at' => now('UTC')->subSeconds(ReportExport::TIMEOUT + 70)]);
        $this->getJson(route('app.report-exports.show', $export))->assertOk()->assertJsonPath('status', 'failed');
        Storage::disk('local')->assertMissing($partialPath);
        $finished = $export->fresh()->finished_at->toIso8601String();
        $error = $export->fresh()->error;
        $this->travel(1)->minutes();
        Storage::disk('local')->put($partialPath, 'late partial file');
        (new GenerateReportExport($export->id))->failed(new \RuntimeException('Late callback'));
        self::assertSame($finished, $export->fresh()->finished_at->toIso8601String());
        self::assertSame($error, $export->fresh()->error);
        Storage::disk('local')->assertMissing($partialPath);
        $response = $this->postJson(route('app.reports.exports.store', $report))->assertAccepted();
        $id = $response->json('id');
        $this->app->call([new GenerateReportExport($id), 'handle']);
        $ready = ReportExport::query()->findOrFail($id);
        $ready->update(['expires_at' => now('UTC')->subMinute()]);
        $this->get(route('app.report-exports.download', $ready))->assertStatus(410);
        $this->getJson(route('app.report-exports.show', $ready))->assertOk()->assertJsonPath('status', 'expired');
        $this->artisan('model:prune', ['--model' => [ReportExport::class]])->assertSuccessful();
        self::assertNull($ready->fresh());
        Storage::disk('local')->assertMissing($ready->path);
        self::assertNotNull($export->fresh());
    }

    public function test_long_csv_is_streamed_in_batches_with_bounded_memory_and_unique_row_keys(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $payload = json_encode(['large field' => str_repeat('x', 65536)]);
        for ($batch = 0; $batch < 10; $batch++) {
            $rows = [];
            for ($index = 0; $index < 100; $index++) {
                $rows[] = ['dealer_id' => $dealer->id, 'first_name' => sprintf('Customer%04d', $batch * 100 + $index), 'last_name' => 'Test', 'email' => '', 'phone_number' => '', 'custom' => $payload, 'created_date' => '2026-07-10'];
            }
            DB::table('contacts')->insert($rows);
        }
        unset($rows);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $baseline = memory_get_usage(true);
        $result = app(ReportRunner::class)->export($report, '2026-07-01', '2026-07-31');
        self::assertInstanceOf(LazyCollection::class, $result['rows']);
        $stream = tmpfile();
        $count = app(ReportCsv::class)->write($stream, $result);
        self::assertSame(1000, $count);
        self::assertLessThan(48 * 1024 * 1024, memory_get_peak_usage(true) - $baseline);
        rewind($stream);
        $csv = stream_get_contents($stream);
        self::assertStringContainsString('Customer0000', $csv);
        self::assertStringContainsString('Customer0999', $csv);
        fclose($stream);
        $limited = app(ReportRunner::class)->export($report, '2026-07-01', '2026-07-31', maxRows: 425);
        self::assertTrue($limited['truncated']);
        self::assertSame(1000, $limited['total']);
        self::assertCount(425, $limited['rows']->all(), 'Batch keys must not replace earlier rows.');
        $wide = app(ReportRunner::class)->export($report, '2026-07-01', '2026-07-31', maxRows: 425, maxCells: 600);
        self::assertSame(300, $wide['row_limit']);
        self::assertCount(300, $wide['rows']->all());
    }

    public function test_csv_formats_dates_keeps_numeric_credits_and_escapes_formulas_in_headers_and_cells(): void
    {
        $stream = tmpfile();
        app(ReportCsv::class)->write($stream, [
            'columns' => [['key' => 'date', 'label' => '=Header', 'type' => 'date'], ['key' => 'text', 'label' => 'Text', 'type' => 'text'], ['key' => 'amount', 'label' => 'Amount', 'type' => 'money']],
            'rows' => [['date' => '2026-07-10', 'text' => "\t=HYPERLINK(\"url\")", 'amount' => -20.5]],
            'summary' => [['label' => 'Total', 'value' => -20.5]], 'truncated' => true, 'row_limit' => 100000,
        ]);
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        self::assertStringContainsString("'=Header", $csv);
        self::assertStringContainsString('10/07/2026', $csv);
        self::assertStringContainsString("'\t=HYPERLINK", $csv);
        self::assertStringContainsString('-20.5', $csv);
        self::assertStringNotContainsString("'-20.5", $csv);
        self::assertStringContainsString('100,000 rows', $csv);
    }

    public function test_legacy_csv_url_redirects_without_running_export_and_print_applies_the_limit_early(): void
    {
        [$dealer, $user, $report] = $this->fixture();
        $exportRead = false;
        DB::listen(function ($query) use (&$exportRead): void {
            if (str_contains($query->sql, 'from "contacts"')) {
                $exportRead = true;
            }
        });
        $this->actingAs($user)->get(route('app.reports.export', $report))->assertRedirect(route('app.reports.show', $report));
        self::assertFalse($exportRead);
        Queue::assertNothingPushed();
        for ($batch = 0; $batch < 10; $batch++) {
            $rows = [];
            for ($index = 0; $index < 500; $index++) {
                $rows[] = ['dealer_id' => $dealer->id, 'first_name' => sprintf('Print%04d', $batch * 500 + $index), 'last_name' => 'Test', 'email' => '', 'phone_number' => ''];
            }
            DB::table('contacts')->insert($rows);
        }
        $this->contact($dealer, 'A'.str_repeat('x', 3000), '2026-07-10');
        $response = $this->get(route('app.reports.print', $report))->assertOk()->assertSee('first 5,000 rows');
        $response->assertSee('Print4998')->assertDontSee('Print4999');
        self::assertStringNotContainsString(str_repeat('x', 3000), $response->getContent());
    }

    private function runWorker(string $id): void
    {
        $queue = new SyncQueue;
        $queue->setContainer($this->app);
        $queue->push(new GenerateReportExport($id));
    }

    private function fixture(): array
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['type' => 'accounts', 'permissions' => 'accounts']);
        $report = Report::query()->create(['dealer_id' => $dealer->id, 'title' => 'Customers', 'section' => 'contacts', 'created_by' => $user->name,
            'created_by_user_id' => $user->id, 'fields' => ['first_name', 'created_date'], 'rules' => [], 'share' => []]);

        return [$dealer, $user, $report];
    }

    private function contact(Dealer $dealer, string $name, string $date): Contact
    {
        return Contact::query()->create(['dealer_id' => $dealer->id, 'first_name' => $name, 'last_name' => 'Customer', 'email' => '', 'phone_number' => '', 'created_date' => $date]);
    }
}
