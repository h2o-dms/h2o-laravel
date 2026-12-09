<?php

namespace Tests\Feature;

use App\JobCards\JobCardTemplateData;
use App\ListViews\ListViewRegistry;
use App\Mail\DealerWelcomeMail;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCardTemplate;
use App\Models\MailSetting;
use App\Models\Report;
use App\Models\SavedView;
use App\Models\User;
use App\Reports\ReportCatalog;
use App\Reports\ReportSection;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class DealerOnboardingTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->travelTo(now()->setDate(2026, 10, 20)->setTime(12, 0));
        config(['mail.default' => 'smtp', 'app.url' => 'https://dealer.example.test']);
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_new_dealers_receive_standard_data_and_usable_administrator_access(): void
    {
        $existingDealer = Dealer::factory()->create();
        $response = $this->actingAs($this->admin(), 'admin')->post(route('admin.dealers.store'), $this->payload());
        $response->assertSessionHasNoErrors();
        $dealer = Dealer::query()->where('email', $this->payload()['email'])->firstOrFail();
        $this->assertSame('123.45', $dealer->monthly_value);
        $this->assertTrue($dealer->onboarding_pending);
        $response->assertRedirect(route('admin.dealers.edit', $dealer));
        $response->assertSessionMissing('temporary_password');
        $mail = Mail::sent(DealerWelcomeMail::class)->sole();
        $this->assertTrue($mail->hasTo($dealer->email));
        $password = $mail->content()->with['temporaryPassword'];
        $mail->assertSeeInHtml($password)
            ->assertSeeInHtml('Ava Murphy')
            ->assertSeeInHtml($dealer->email)
            ->assertSeeInHtml('https://dealer.example.test/login');
        $this->assertSame(20, strlen($password));
        $administrator = User::query()->where('dealer_id', $dealer->id)->where('type', 'administrator')->firstOrFail();
        $this->assertSame($dealer->email, $administrator->email);
        $this->assertTrue(Hash::check($password, $administrator->password));
        $this->assertTrue($administrator->password_reset_required);
        $this->assertTrue($administrator->canAccessApp());
        $this->assertFalse($administrator->canAccessAdmin());
        $this->assertSame(3, User::query()->where('dealer_id', $dealer->id)->count());
        foreach (User::query()->where('dealer_id', $dealer->id)->get() as $user) {
            $this->assertFalse(Hash::check('password', $user->password));
        }

        $this->assertSame(['both', 'customer', 'supplier'], Contact::query()->where('dealer_id', $dealer->id)->orderBy('type')->pluck('type')->all());
        foreach (Contact::query()->where('dealer_id', $dealer->id)->get() as $contact) {
            $this->assertSame('active', $contact->status);
            $this->assertNull($contact->xero_id);
            $this->assertSame(['no'], array_values(array_unique($contact->gdpr)));
            $this->assertSame(['no'], array_values(array_unique($contact->comms)));
        }
        foreach (['vat_types' => 11, 'costs' => 17, 'custom_categories' => 1, 'categories' => 1, 'vehicle_types' => 3,
            'payment_partners' => 3, 'parts' => 1, 'job_cards_templates' => 1, 'email_templates' => 2, 'reports' => 6, 'job_card_pipelines' => 7] as $table => $count) {
            $this->assertSame($count, DB::table($table)->where('dealer_id', $dealer->id)->count(), $table);
            $this->assertSame(0, DB::table($table)->where('dealer_id', $existingDealer->id)->count(), $table.' from another dealer');
        }
        $this->assertSame(['Finance Company (Sample)', 'Warranty Company (Sample)'],
            DB::table('payment_partners')->where('dealer_id', $dealer->id)->where('status', 'archived')->orderBy('name')->pluck('name')->all());
        $this->assertSame(['No Deal Yet', 'Converted', 'Unassigned'], DB::table('job_card_pipelines')->where('dealer_id', $dealer->id)
            ->where('entity', 'lead')->where('is_default', true)->orderBy('board')->pluck('name')->all());
        $keys = app(ListViewRegistry::class)->keys();
        $this->assertEqualsCanonicalizing($keys, SavedView::query()->where('dealer_id', $dealer->id)->pluck('listing_key')->all());
        foreach (SavedView::query()->where('dealer_id', $dealer->id)->get() as $view) {
            $this->assertTrue($view->is_system);
            $this->assertTrue($view->is_default);
            $this->assertSame('dealer', $view->visibility);
            $this->assertNull($view->owner_id);
            $this->assertNotEmpty($view->columns);
        }
        $template = JobCardTemplateData::forForm(JobCardTemplate::query()->where('dealer_id', $dealer->id)->firstOrFail());
        $this->assertSame(0, $template['missing_items']);
        $this->assertSame(['cost', 'part'], array_column($template['lines'], 'item_type'));
        $this->assertSame('Retail Labour', $template['lines'][0]['description']);
        $this->assertSame('Part Sample', $template['lines'][1]['description']);

        foreach (Report::query()->where('dealer_id', $dealer->id)->get() as $report) {
            $this->assertTrue($report->is_system);
            foreach ($report->fields as $field) {
                $this->assertNotNull(app(ReportCatalog::class)->resolve(ReportSection::from($report->section), $dealer->id, $field), $report->title.': '.$field);
            }
        }
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('integrations', 0);
    }

    public function test_only_dealer_user_managers_can_complete_team_onboarding(): void
    {
        $dealer = Dealer::factory()->create(['onboarding_pending' => true]);
        $other = Dealer::factory()->create(['onboarding_pending' => true]);
        $staff = User::factory()->create(['dealer_id' => $dealer->id, 'permissions' => 'service manager']);
        $manager = User::factory()->create(['dealer_id' => $dealer->id, 'permissions' => 'administrator']);
        $url = route('app.users.onboarding.complete');

        $this->actingAs($staff)->patch($url)->assertForbidden();
        $this->actingAs($manager)->patch($url)->assertSessionHasNoErrors();
        $this->assertFalse($dealer->refresh()->onboarding_pending);
        $this->assertTrue($other->refresh()->onboarding_pending);
    }

    public function test_administrator_names_and_unique_login_are_required_before_creating_any_data(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.dealers.store'), [
            ...$this->payload(), 'first_name' => '', 'last_name' => '',
        ])->assertSessionHasErrors(['first_name', 'last_name']);
        $this->assertDatabaseCount('dealers', 0);
        User::factory()->create(['email' => $this->payload()['email']]);
        $this->post(route('admin.dealers.store'), $this->payload())->assertSessionHasErrors('email');
        $this->assertDatabaseCount('dealers', 0);
        $this->assertDatabaseCount('contacts', 0);
        Mail::assertNothingSent();
    }

    public function test_backoffice_can_edit_and_preview_the_welcome_email_used_for_new_dealers(): void
    {
        $settings = MailSetting::create([
            'host' => 'smtp.example.test', 'password' => 'saved-smtp-secret', 'from_address' => 'h2o@example.test', 'from_name' => 'H2O',
        ]);
        $edit = route('admin.mail-settings.dealer-welcome.update');
        $preview = route('admin.mail-settings.dealer-welcome.preview');
        $template = ['subject' => 'Getting started with [DEALER]', 'body' => '<p>Welcome, <strong>[ADMIN NAME]</strong>!</p><script>unsafePayload()</script>'];
        $restricted = $this->admin();
        $restricted->update(['admin_permissions' => ['dealers.manage']]);
        $this->actingAs($restricted, 'admin')->put($edit, $template)->assertForbidden();
        $this->get($preview)->assertForbidden();
        $this->actingAs($this->admin(), 'admin')->get(route('admin.mail-settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('dealer_welcome_template.subject', 'Your H2O dealer account is ready')
            ->where('dealer_welcome_preview', $preview));
        $this->put($edit, [...$template, 'subject' => "Welcome\nBcc: someone@example.test"])->assertSessionHasErrors('subject');
        $this->put($edit, $template)->assertSessionHasNoErrors();
        $this->assertSame('smtp.example.test', $settings->fresh()->host);
        $this->assertSame('saved-smtp-secret', $settings->fresh()->password);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'mail_settings.dealer_welcome_updated']);
        $this->get($preview)->assertOk()->assertSee('Jordan Murphy')->assertSee('administrator@example.test')
            ->assertSee('ExamplePassword123')->assertDontSee('unsafePayload');
        Mail::assertNothingSent();

        $this->post(route('admin.dealers.store'), $this->payload())->assertSessionHasNoErrors();
        $mail = Mail::sent(DealerWelcomeMail::class)->sole();
        $this->assertSame('Getting started with New H2O Motors', $mail->envelope()->subject);
        $mail->assertSeeInHtml('Ava Murphy')->assertSeeInHtml($this->payload()['email'])
            ->assertSeeInHtml($mail->content()->with['temporaryPassword'])
            ->assertSeeInText('Welcome, Ava Murphy!')
            ->assertSeeInText('https://dealer.example.test/login');
    }

    public function test_administrator_must_replace_the_emailed_password_before_using_the_app(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.dealers.store'), $this->payload())->assertSessionHasNoErrors();
        $administrator = User::query()->where('email', $this->payload()['email'])->sole();
        $temporaryPassword = Mail::sent(DealerWelcomeMail::class)->sole()->content()->with['temporaryPassword'];
        $newPassword = 'MyNewPassword419';
        $changePage = route('app.profile.password.change');
        $login = ['email' => $administrator->email, 'password' => $temporaryPassword];
        Auth::shouldUse('web');

        $this->post(route('login.store'), $login)->assertRedirect($changePage);
        $temporarySessionHash = session('password_hash_web');
        $this->assertNotEmpty($temporarySessionHash);
        $this->get($changePage)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ChangeTemporaryPassword')->where('auth.user', null)->has('communications.notifications.latest', 0));
        $this->get(route('app.contacts.index'))->assertRedirect($changePage);
        $this->postJson('/broadcasting/auth', ['channel_name' => 'private-user.'.$administrator->id])->assertForbidden();
        $this->put(route('app.profile.update'))->assertRedirect($changePage);
        $this->from($changePage)->put(route('app.profile.password'), [
            'current_password' => $temporaryPassword, 'password' => $temporaryPassword, 'password_confirmation' => $temporaryPassword,
        ])->assertSessionHasErrors('password');
        $this->assertTrue($administrator->fresh()->password_reset_required);

        $this->put(route('app.profile.password'), [
            'current_password' => $temporaryPassword, 'password' => $newPassword, 'password_confirmation' => $newPassword,
        ])->assertRedirectToRoute('app.dashboard');
        $this->assertFalse($administrator->fresh()->password_reset_required);
        $this->get(route('app.contacts.index'))->assertOk();

        $this->withSession(['password_hash_web' => $temporarySessionHash])
            ->get(route('app.contacts.index'))->assertRedirectToRoute('login');
        $this->post(route('login.store'), $login)->assertSessionHasErrors('email');
        $this->post(route('login.store'), [...$login, 'password' => $newPassword])->assertRedirectToRoute('app.contacts.index');
    }

    public function test_a_log_mailer_does_not_receive_temporary_credentials(): void
    {
        config(['mail.default' => 'log']);
        $this->actingAs($this->admin(), 'admin')->post(route('admin.dealers.store'), $this->payload())
            ->assertSessionHas('error')->assertSessionHas('temporary_password');
        Mail::assertNothingSent();
        $this->assertDatabaseCount('dealers', 1);
    }

    public function test_smtp_failure_keeps_the_created_dealer_and_exposes_the_fallback_once(): void
    {
        Mail::shouldReceive('to')->with($this->payload()['email'])->once()->andThrow(new TransportException('SMTP unavailable'));
        $response = $this->actingAs($this->admin(), 'admin')->post(route('admin.dealers.store'), $this->payload());
        $dealer = Dealer::query()->sole();
        $administrator = User::query()->where('email', $dealer->email)->sole();
        $response->assertRedirectToRoute('admin.dealers.edit', $dealer)->assertSessionHas('error')
            ->assertSessionHas('temporary_password_for', 'Ava Murphy');
        $this->assertTrue(Hash::check(session('temporary_password'), $administrator->password));
        $this->get(route('admin.dealers.edit', $dealer))->assertOk();
        $this->get(route('admin.dealers.edit', $dealer))->assertSessionMissing('temporary_password');
    }

    public function test_monthly_value_rejects_negative_values_and_excess_precision(): void
    {
        $this->actingAs($this->admin(), 'admin');
        foreach (['-1.00', '100000000.00', '1.234'] as $value) {
            $this->post(route('admin.dealers.store'), [...$this->payload(), 'monthly_value' => $value])
                ->assertSessionHasErrors('monthly_value');
        }
        $this->assertDatabaseCount('dealers', 0);
    }

    public function test_editing_a_dealer_does_not_recreate_or_reset_initial_data(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.dealers.store'), $this->payload())->assertSessionHasNoErrors();
        $dealer = Dealer::query()->firstOrFail();
        $report = Report::query()->where('dealer_id', $dealer->id)->firstOrFail();
        $report->update(['title' => 'My customised report']);
        $password = User::query()->where('email', $dealer->email)->value('password');
        $this->put(route('admin.dealers.update', $dealer), [
            ...$this->payload(), 'name' => 'Updated Company', 'first_name' => '', 'last_name' => '', 'monthly_value' => '250.50',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Updated Company', $dealer->fresh()->name);
        $this->assertSame('250.50', $dealer->fresh()->monthly_value);
        $this->assertSame('My customised report', $report->fresh()->title);
        $this->assertDatabaseCount('reports', 6);
        $this->assertDatabaseCount('contacts', 3);
        $this->assertSame($password, User::query()->where('email', $dealer->email)->value('password'));
        $this->assertDatabaseCount('users', 4);
        Mail::assertSentCount(1);
    }

    public function test_a_failure_in_standard_data_rolls_back_the_entire_dealer_creation(): void
    {
        Report::creating(function (Report $report): void {
            if ($report->title === 'Sold Vehicles') {
                throw new RuntimeException('Report creation failed');
            }
        });
        try {
            $this->withoutExceptionHandling()->actingAs($this->admin(), 'admin')->post(route('admin.dealers.store'), $this->payload());
            $this->fail('The report failure should abort dealer creation.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Report creation failed', $exception->getMessage());
        } finally {
            Report::flushEventListeners();
        }
        foreach (['dealers', 'views', 'reports', 'contacts', 'costs', 'parts', 'parts_extras', 'job_cards_templates',
            'email_templates', 'vat_types', 'categories', 'custom_categories', 'payment_partners', 'vehicle_types', 'admin_audit_logs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 1);
        Mail::assertNothingSent();
    }

    private function admin(): User
    {
        return User::factory()->create([
            'admin_name' => 'Backoffice Admin', 'admin_status' => 'active',
            'can_access_admin' => true, 'admin_permissions' => ['*'],
        ]);
    }

    private function payload(): array
    {
        return [
            'name' => 'New H2O Motors', 'first_name' => 'Ava', 'last_name' => 'Murphy',
            'email' => 'hello@newh2o.ie', 'contact_number' => '01 555 0100', 'status' => 'active', 'currency' => 'EUR',
            'monthly_value' => '123.45',
            'simi' => false, 'sales_sheet' => 0, 'closed_pipeline_enabled' => false, 'plan_id' => null,
        ];
    }
}
