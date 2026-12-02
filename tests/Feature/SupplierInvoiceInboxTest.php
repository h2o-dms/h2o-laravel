<?php

namespace Tests\Feature;

use App\Invoices\IncomingInvoices;
use App\Jobs\CombineSupplierInvoicePdf;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Mpdf\Mpdf;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class SupplierInvoiceInboxTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        (require database_path('migrations/2026_12_02_100000_create_supplier_invoice_inbox.php'))->up();
    }

    public function test_pdf_intake_deduplicates_and_extracts_a_draft_visible_only_to_the_receiving_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $actor = User::factory()->create(['dealer_id' => $dealer->id, 'permissions' => 'administrator']);
        $outsider = User::factory()->create(['dealer_id' => $other->id, 'permissions' => 'administrator']);
        DB::table('invoice_inboxes')->insert([
            'dealer_id' => $dealer->id, 'address' => 'invoices.first@example.test', 'folder' => null, 'enabled' => true,
        ]);
        $part = DB::table('parts')->insertGetId(['dealer_id' => $dealer->id, 'code' => 'AB01', 'name' => 'Filter', 'status' => 'active']);
        DB::table('parts')->insert(['dealer_id' => $other->id, 'code' => 'AB01', 'name' => 'Other dealer filter', 'status' => 'active']);
        File::ensureDirectoryExists(storage_path('framework/cache/mpdf'));
        $renderer = new Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]);
        $renderer->WriteHTML('Supplier invoice INV-123');
        $pdf = $renderer->Output('', 'S');
        $invoices = app(IncomingInvoices::class);
        $this->assertFalse($invoices->receive($dealer->id, 'supplier.pdf', $pdf, null, true, 'invoices.other@example.test'));
        $this->assertTrue($invoices->receive($dealer->id, 'supplier.pdf', $pdf, null, false));
        $this->assertFalse($invoices->receive($dealer->id, 'other-name.pdf', $pdf, null, false));
        config(['invoice-inbox.imap_user' => null, 'invoice-inbox.openai_key' => 'test-only']);
        Http::fake(['api.openai.com/*' => Http::response([
            'status' => 'completed', 'output' => [['content' => [[
                'type' => 'output_text',
                'text' => json_encode(['scope' => 'single', 'type' => 'parts-invoice', 'reference' => 'INV-123', 'lines' => [['code' => ' ab01 ', 'description' => 'Supplier filter']]]),
            ]]]],
        ])]);
        $this->artisan('invoices:import-supplier-pdfs')->assertSuccessful();
        Http::assertSent(fn ($request) => $request['store'] === false && str_starts_with($request['input'][0]['content'][0]['file_data'], 'data:application/pdf;base64,'));
        $invoice = DB::table('incoming_invoices')->first();
        $this->assertSame('review', $invoice->status);
        $this->actingAs($outsider)->get(route('app.incoming-invoices.pdf', $invoice->id))->assertNotFound();
        $this->actingAs($actor)->get(route('app.incoming-invoices.show', $invoice->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/IncomingInvoices/Show')->where('draft.reference', 'INV-123'));
        $this->get(route('app.incoming-invoices.pdf', $invoice->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('app.part-purchases.create', ['incoming_invoice' => $invoice->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('incoming_invoice.part_matches.AB01.id', $part));

        DB::table('incoming_invoices')->where('id', $invoice->id)->update([
            'status' => 'approved', 'approved_at' => now(), 'approved_by' => $actor->id,
        ]);
        (new CombineSupplierInvoicePdf($dealer->id, $invoice->id))->handle();
        $response = $this->get(route('app.incoming-invoices.pdf', [$invoice->id, 'approved' => 1]))->assertOk();
        $parser = new Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]);
        $this->assertSame(2, $parser->setSourceFile(StreamReader::createByString($response->getContent())));
    }

    public function test_approval_is_atomic_with_the_record_and_a_stale_request_does_not_post_again(): void
    {
        Queue::fake();
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->create(['dealer_id' => $dealer->id, 'permissions' => 'administrator']);
        $invoices = app(IncomingInvoices::class);
        $id = $invoices->rows($dealer->id)->insertGetId([
            'dealer_id' => $dealer->id, 'filename' => 'supplier.pdf', 'fingerprint' => str_repeat('a', 64),
            'type' => 'parts-invoice', 'status' => 'review', 'source_pdf' => '%PDF-mocked', 'revision' => 1,
        ]);
        $request = Request::create('/', 'POST', [
            'incoming_invoice_id' => $id, 'incoming_invoice_revision' => 1, 'supplier_id' => 4, 'supplier_reference' => 'INV-9',
        ]);
        $request->setUserResolver(fn () => $actor);
        try {
            $invoices->post($request, 'parts-invoice', function () use ($dealer): never {
                Dealer::query()->whereKey($dealer->id)->update(['name' => 'Should roll back']);
                throw ValidationException::withMessages(['lines' => 'Invalid amounts.']);
            });
            $this->fail('Posting should fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines', $exception->errors());
        }
        $this->assertSame($dealer->name, $dealer->refresh()->name);
        $this->assertDatabaseHas('incoming_invoices', ['id' => $id, 'status' => 'review', 'revision' => 1]);
        $invoices->post($request, 'parts-invoice', fn () => $dealer);
        $this->assertDatabaseHas('incoming_invoices', ['id' => $id, 'status' => 'approved', 'approved_by' => $actor->id, 'revision' => 2]);
        Queue::assertPushed(CombineSupplierInvoicePdf::class, 1);
        $this->expectException(ValidationException::class);
        $invoices->post($request, 'parts-invoice', fn () => $this->fail('The stale request must not post.'));
    }
}
