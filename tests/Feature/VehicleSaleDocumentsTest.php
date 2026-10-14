<?php

namespace Tests\Feature;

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
