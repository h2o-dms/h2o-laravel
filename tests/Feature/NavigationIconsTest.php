<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Option;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class NavigationIconsTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        Storage::fake('local');
    }

    public function test_admin_can_upload_replace_and_remove_the_global_icon_with_audit_and_shared_urls(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->get(route('admin.branding.edit'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Branding/Edit')->where('icon_url', null));
        $this->post(route('admin.branding.store'), ['file' => UploadedFile::fake()->image('system.png', 256, 256)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $path = Option::query()->where('title', 'system_navigation_icon')->sole()->value;
        Storage::disk('local')->assertExists($path);
        $response = $this->get(route('admin.branding.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('branding.system_icon_url', fn ($url) => str_contains($url, '/branding/icon?v='))
            ->where('auth.can.admin_manage_branding', true));
        $url = $response->inertiaProps('icon_url');
        $this->post(route('admin.branding.store'), ['file' => UploadedFile::fake()->image('replacement.jpg', 128, 128)])
            ->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $newPath = Option::query()->where('title', 'system_navigation_icon')->sole()->value;
        $this->get(route('admin.branding.edit'))->assertInertia(fn (Assert $page) => $page->where('icon_url', fn ($newUrl) => $url !== $newUrl));
        $this->delete(route('admin.branding.destroy'))->assertRedirect();
        Storage::disk('local')->assertMissing($newPath);
        $this->assertNull(Option::query()->where('title', 'system_navigation_icon')->sole()->value);
        $this->assertDatabaseHas('admin_audit_logs', ['actor_user_id' => $admin->id, 'action' => 'branding.icon_updated']);
        $this->assertDatabaseHas('admin_audit_logs', ['actor_user_id' => $admin->id, 'action' => 'branding.icon_removed']);
    }

    public function test_global_icon_is_visible_on_login_and_public_image_route(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.branding.store'), [
            'file' => UploadedFile::fake()->image('system.png', 256, 256),
        ])->assertSessionHasNoErrors();
        auth('admin')->logout();
        $this->get(route('branding.icon'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('branding.system_icon_url', fn ($url) => filled($url)));
    }

    public function test_branding_management_requires_its_admin_permission(): void
    {
        $limited = $this->admin(['dealers.view']);
        $this->actingAs($limited, 'admin')->get(route('admin.branding.edit'))->assertForbidden();
        $this->post(route('admin.branding.store'), ['file' => UploadedFile::fake()->image('icon.png', 256, 256)])->assertForbidden();
        $this->delete(route('admin.branding.destroy'))->assertForbidden();
        $this->assertDatabaseMissing('options', ['title' => 'system_navigation_icon']);
    }

    public function test_dealer_icon_is_independent_of_invoice_logo_and_visible_to_workspace_users(): void
    {
        $dealer = Dealer::factory()->create(['invoice' => ['logo' => 'invoice-logo.png', 'Footer Text' => 'Keep footer']]);
        $accounts = $this->user($dealer, 'accounts');
        $this->actingAs($accounts)->post(route('app.dealer-info.icon.store'), ['file' => UploadedFile::fake()->image('dealer.png', 256, 256)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $path = $dealer->refresh()->invoice['navigation_icon'];
        Storage::disk('local')->assertExists($path);
        $this->assertSame('invoice-logo.png', $dealer->invoice['logo']);
        $this->assertSame('Keep footer', $dealer->invoice['Footer Text']);
        $this->actingAs($accounts->fresh())->get(route('app.dealer-info.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('dealer_info.icon_url', fn ($url) => str_contains($url, '/manage/dealer-info/icon?'))
            ->where('dealer.icon_url', fn ($url) => filled($url)));
        $this->actingAs($this->user($dealer, 'service advisor'))->get(route('app.dealer-info.icon'))->assertOk();
        $this->get(route('app.dealer-info.edit'))->assertForbidden();
        $this->post(route('app.dealer-info.icon.store'), ['file' => UploadedFile::fake()->image('unauthorized.png', 256, 256)])->assertForbidden();
        $this->delete(route('app.dealer-info.icon.destroy'))->assertForbidden();
        $this->actingAs($this->user($dealer, 'technician'))->get(route('app.dealer-info.icon'))->assertOk();
        $this->post(route('app.dealer-info.icon.store'), ['file' => UploadedFile::fake()->image('technician.png', 256, 256)])->assertForbidden();
        $this->delete(route('app.dealer-info.icon.destroy'))->assertForbidden();
        $this->actingAs($accounts)->post(route('app.dealer-info.icon.store'), ['file' => UploadedFile::fake()->image('replacement.png', 256, 256)])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $path = $dealer->refresh()->invoice['navigation_icon'];
        $this->delete(route('app.dealer-info.icon.destroy'))->assertRedirect();
        Storage::disk('local')->assertMissing($path);
        $this->assertNull($dealer->refresh()->invoice['navigation_icon']);
        $this->assertSame('invoice-logo.png', $dealer->invoice['logo']);
        $this->get(route('app.dealer-info.icon'))->assertNotFound();
    }

    public function test_icons_cannot_be_read_or_deleted_across_dealers_or_outside_their_managed_directory(): void
    {
        $owner = Dealer::factory()->create();
        $this->actingAs($this->user($owner, 'accounts'))->post(route('app.dealer-info.icon.store'), [
            'file' => UploadedFile::fake()->image('owner.png', 256, 256),
        ])->assertSessionHasNoErrors();
        $path = $owner->refresh()->invoice['navigation_icon'];
        $other = Dealer::factory()->create(['invoice' => ['navigation_icon' => $path]]);
        $this->actingAs($this->user($other, 'accounts'))->get(route('app.dealer-info.icon', ['dealer' => $owner->id]))->assertNotFound();
        $this->delete(route('app.dealer-info.icon.destroy'))->assertRedirect();
        Storage::disk('local')->assertExists($path);
        Storage::disk('local')->put('sensitive.txt', 'private');
        Option::query()->create(['title' => 'system_navigation_icon', 'value' => 'sensitive.txt']);
        $this->get(route('branding.icon'))->assertNotFound();
        $this->actingAs($this->admin(), 'admin')->delete(route('admin.branding.destroy'))->assertRedirect();
        Storage::disk('local')->assertExists('sensitive.txt');
    }

    public function test_invalid_images_dimensions_and_file_sizes_are_rejected_without_replacing_icons(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.branding.store'), ['file' => UploadedFile::fake()->image('valid.png', 256, 256)])
            ->assertSessionHasNoErrors();
        $path = Option::query()->where('title', 'system_navigation_icon')->sole()->value;
        foreach ([UploadedFile::fake()->image('tiny.png', 32, 32), UploadedFile::fake()->image('large.png', 2049, 64),
            UploadedFile::fake()->image('heavy.png', 256, 256)->size(2049), UploadedFile::fake()->createWithContent('unsafe.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('not-an-image.png', 'not an image')] as $file) {
            $this->post(route('admin.branding.store'), ['file' => $file])->assertSessionHasErrors('file');
            $this->assertSame($path, Option::query()->where('title', 'system_navigation_icon')->sole()->value);
        }
        Storage::disk('local')->assertExists($path);
        $this->assertCount(1, Storage::disk('local')->allFiles('branding/system-icon'));
    }

    private function admin(array $permissions = ['branding.manage']): User
    {
        return User::factory()->create(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => $permissions]);
    }

    private function user(Dealer $dealer, string $role): User
    {
        return User::factory()->forDealer($dealer)->create(['type' => $role, 'permissions' => $role]);
    }
}
