<?php

namespace Tests\Feature;

use App\Documents\VehicleSalePdf;
use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\SimiFormMail;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Sale;
use App\Models\SaleExtra;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfString;
use setasign\Fpdi\PdfReader\PdfReader;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class VehicleSaleDocumentsTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_enabled_dealer_can_open_both_legacy_pdf_templates(): void
    {
        $dealer = Dealer::factory()->create(['simi' => true, 'sales_sheet' => 1]);
        $user = $this->user($dealer, 'sales executive');
        $sale = $this->sale($dealer);

        foreach (['sales-sheet', 'simi'] as $document) {
            $response = $this->actingAs($user)->get(route("app.vehicle-sales.{$document}", $sale));
            $response->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $response->getContent());
            $this->assertGreaterThan(200000, strlen($response->getContent()));
        }

        $this->actingAs($user)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])->get(route('app.vehicle-sales.show', $sale))
            ->assertOk()
            ->assertJsonPath('props.actions.simi_pdf_url', route('app.vehicle-sales.simi', $sale))
            ->assertJsonPath('props.actions.sales_sheet_url', route('app.vehicle-sales.sales-sheet', $sale));

        $this->actingAs($user)->get(route('app.vehicles.show', $sale->vehicle_id))
            ->assertOk()
            ->assertJsonPath('props.actions.simi_pdf_url', route('app.vehicle-sales.simi', $sale))
            ->assertJsonPath('props.actions.sales_sheet_url', route('app.vehicle-sales.sales-sheet', $sale));
    }

    public function test_simi_vehicle_details_and_odometer_fit_both_contract_copies(): void
    {
        $sale = $this->sale(Dealer::factory()->create(['simi' => true]));
        $sale->vehicle->update(['chassis' => 'JTDBR32E720123456', 'trim' => 'Dynamic Edition']);
        $sale->vehicle->extra->update(['engine' => '1798', 'fuel' => 'Petrol']);

        foreach (['182000', '1234567'] as $reading) {
            $sale->extra->update(['odometer' => $reading]);
            $reader = new PdfReader(new PdfParser(StreamReader::createByString(app(VehicleSalePdf::class)->simi($sale))));
            self::assertSame(6, $reader->getPageCount());
            foreach ([1, 4] as $page) {
                $positions = collect($this->pdfTextPositions($reader->getPage($page)->getContentStream()));
                $fields = $positions->keyBy('text');
                foreach ([
                    ['Toyota', 83.3, 88.3], ['Corolla', 92.8, 97.8], ['1798', 102.3, 107.3],
                    ['Blue', 111.8, 116.8], ['Dynamic Edition', 121.3, 126.3], ['Petrol', 130.8, 135.8],
                    ['JTDBR32E720123456', 160.5, 164],
                ] as [$text, $top, $bottom]) {
                    self::assertArrayHasKey($text, $fields->all());
                    self::assertGreaterThan($top, $fields[$text]['baseline']);
                    self::assertLessThan($bottom, $fields[$text]['baseline']);
                }
                $digits = $positions->filter(fn ($field) => $field['x'] >= 45.17 && $field['x'] < 73.66
                    && $field['baseline'] > 170 && $field['baseline'] < 174)->values();
                self::assertSame($reading, $digits->pluck('text')->implode(''));
                self::assertCount(strlen($reading) <= 6 ? strlen($reading) : 1, $digits);
                foreach ($digits as $index => $digit) {
                    self::assertGreaterThan(45.17 + $index * 4.75, $digit['x']);
                    self::assertLessThan(49.91 + $index * 4.75, $digit['x']);
                }
                self::assertLessThan(174, $fields['XX']['baseline']);
            }
        }
    }

    public function test_simi_trade_in_fields_fit_both_purchase_contract_copies(): void
    {
        $dealer = Dealer::factory()->create(['simi' => true]);
        $sale = $this->sale($dealer);
        $sale->update(['discount' => 750, 'salesperson_name' => 'Sales Person']);
        $trade = Vehicle::query()->create([
            'dealer_id' => $dealer->id, 'make_name' => 'Vauxhall', 'model_name' => 'Zafira',
            'registration' => '141 MO 1655', 'chassis' => 'W0LPD9EN0E2046255',
            'stock_number' => 11335, 'purchase_price' => 12500, 'date_bought' => '2026-10-14',
        ]);
        $extra = VehicleExtra::query()->create(['id' => $trade->id, 'colour' => 'White', 'first_reg' => '2014-01-13']);
        $sale->extra->update(['trade_vehicle_id' => $trade->id]);

        foreach ([0, 182000, 1234567] as $reading) {
            $extra->update(['odometer' => $reading]);
            $sale->extra->unsetRelation('tradeVehicle');
            $reader = new PdfReader(new PdfParser(StreamReader::createByString(app(VehicleSalePdf::class)->simi($sale))));
            foreach ([2, 5] as $page) {
                $positions = collect($this->pdfTextPositions($reader->getPage($page)->getContentStream()));
                $fields = $positions->keyBy('text');
                foreach ([
                    ['Vauxhall', 37.8, 42], ['Zafira', 37.8, 42], ['White', 37.8, 42],
                    ['141 MO 1655', 42.5, 46.8], ['13/01/2014', 42.5, 46.8], ['W0LPD9EN0E2046255', 47.3, 51.5],
                    ['14/10/2026', 214.8, 219.8], ['Sales Person', 214.8, 219.8],
                    ['13,250.00', 130.5, 134.7], ['750.00', 135.3, 139.4], ['12,500.00', 140.1, 144.2],
                ] as [$text, $top, $bottom]) {
                    self::assertArrayHasKey($text, $fields->all());
                    self::assertGreaterThan($top, $fields[$text]['baseline']);
                    self::assertLessThan($bottom, $fields[$text]['baseline']);
                }
                $references = $positions->where('text', '11335')->values();
                self::assertCount(2, $references);
                self::assertLessThan(22.2, $references[0]['baseline']);
                self::assertLessThan(219.8, $references[1]['baseline']);
                $digits = $positions->filter(fn ($field) => $field['x'] >= 60.37 && $field['x'] < 88.6
                    && $field['baseline'] > 85 && $field['baseline'] < 89.45)->values();
                self::assertSame((string) $reading, $digits->pluck('text')->implode(''));
                self::assertCount(strlen((string) $reading) <= 6 ? strlen((string) $reading) : 1, $digits);
                foreach ($digits as $index => $digit) {
                    self::assertGreaterThan(60.37 + $index * 4.7, $digit['x']);
                    self::assertLessThan(65.07 + $index * 4.7, $digit['x']);
                }
                self::assertLessThan(89.45, $fields['XX']['baseline']);
            }
            foreach ([3, 6] as $page) {
                $positions = $this->pdfTextPositions($reader->getPage($page)->getContentStream());
                self::assertSame('11335', $positions[0]['text']);
                self::assertLessThan(22.2, $positions[0]['baseline']);
            }
        }
    }

    public function test_email_uses_the_same_simi_pdf_and_validates_recipient(): void
    {
        Mail::fake();
        $dealer = Dealer::factory()->create(['simi' => true, 'email_sender_mode' => 'user_dealer']);
        $user = $this->user($dealer, 'sales manager');
        $sale = $this->sale($dealer);
        $route = route('app.vehicle-sales.simi.email', $sale);

        $this->actingAs($user)->post($route, [
            'recipient' => 'invalid',
            'subject' => 'SIMI form',
            'message' => '<p>Please <strong>sign</strong>.</p>',
            'attachments' => [UploadedFile::fake()->createWithContent('notes.txt', 'Signing notes')],
        ])->assertSessionHasErrors('recipient');
        Mail::assertNothingSent();

        $this->actingAs($user)->post($route, [
            'recipient' => 'customer@example.ie',
            'subject' => 'SIMI form',
            'message' => '<p>Please <strong>sign</strong>.</p>',
            'attachments' => [UploadedFile::fake()->createWithContent('notes.txt', 'Signing notes')],
        ])->assertSessionHasNoErrors();

        Mail::assertSent(SimiFormMail::class, function (SimiFormMail $mail) use ($user, $dealer, $sale): bool {
            return $mail->hasTo('customer@example.ie')
                && $mail->envelope()->from->name === $user->name.' — '.$dealer->name
                && $mail->envelope()->from->address === config('mail.from.address')
                && $mail->mailSubject === 'SIMI form'
                && str_starts_with($mail->pdf, '%PDF-')
                && str_contains($mail->render(), 'Please <strong>sign</strong>.')
                && count($mail->attachments()) === 2
                && $mail->attachments()[0]->as === "simi-{$sale->vehicle_id}.pdf"
                && $mail->attachments()[1]->as === 'notes.txt';
        });
    }

    public function test_disabled_features_other_dealers_and_unapproved_roles_cannot_access_documents(): void
    {
        $dealer = Dealer::factory()->create();
        $sale = $this->sale($dealer);
        $user = $this->user($dealer, 'sales executive');

        $this->actingAs($user)->get(route('app.vehicle-sales.simi', $sale))->assertForbidden();
        $this->actingAs($user)->get(route('app.vehicle-sales.sales-sheet', $sale))->assertForbidden();
        $this->actingAs($user)->post(route('app.vehicle-sales.simi.email', $sale), [
            'recipient' => 'customer@example.ie', 'subject' => 'SIMI', 'message' => 'Attached',
        ])->assertForbidden();
        $dealer->update(['simi' => true, 'sales_sheet' => 1]);

        $technician = $this->user($dealer, 'technician');
        $this->actingAs($technician)->get(route('app.vehicle-sales.simi', $sale))->assertForbidden();

        $otherDealer = Dealer::factory()->create(['simi' => true, 'sales_sheet' => 1]);
        $otherUser = $this->user($otherDealer, 'sales manager');
        $this->actingAs($otherUser)->get(route('app.vehicle-sales.simi', $sale))->assertNotFound();
        $this->actingAs($otherUser)->post(route('app.vehicle-sales.simi.email', $sale), [
            'recipient' => 'customer@example.ie', 'subject' => 'SIMI', 'message' => 'Attached',
        ])->assertNotFound();
    }

    private function pdfTextPositions(string $content): array
    {
        preg_match_all('/BT ([\d.]+) ([\d.]+) Td\s+\((.*?)\) Tj/s', $content, $matches, PREG_SET_ORDER);

        return array_map(fn ($match) => [
            'text' => mb_convert_encoding(PdfString::unescape($match[3]), 'UTF-8', 'UTF-16BE'),
            'x' => (float) $match[1] * 25.4 / 72,
            'baseline' => 297 - (float) $match[2] * 25.4 / 72,
        ], $matches);
    }

    private function user(Dealer $dealer, string $role): User
    {
        return User::factory()->forDealer($dealer)->create(['permissions' => $role, 'type' => $role]);
    }

    private function sale(Dealer $dealer): Sale
    {
        $customer = Contact::factory()->forDealer($dealer)->create(['email' => 'customer@example.ie']);
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => '251-D-1234',
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'status' => 'sold',
            'stock_number' => 1234,
        ]);
        VehicleExtra::query()->create(['id' => $vehicle->id, 'colour' => 'Blue', 'odometer' => 32000]);
        $sale = Sale::query()->create([
            'dealer_id' => $dealer->id,
            'vehicle_id' => $vehicle->id,
            'customer_id' => $customer->id,
            'customer_name' => 'Customer Name',
            'status' => 'sold',
            'date' => '2026-09-30 10:00:00',
            'retail_price' => '15000.00',
        ]);
        SaleExtra::query()->create(['id' => $sale->id, 'odometer' => '32000', 'odometer_type' => 'km']);

        return $sale;
    }
}
