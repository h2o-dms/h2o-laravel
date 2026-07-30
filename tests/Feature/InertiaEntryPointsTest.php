<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaEntryPointsTest extends TestCase
{
    public function test_guest_is_redirected_from_root_to_dealer_login(): void
    {
        $this->get('/')
            ->assertRedirect(route('login'));
    }

    public function test_dealer_login_is_an_inertia_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Auth/Login')
                ->where('area', 'app')
                ->where('action', route('login.store'))
                ->where('auth.area', 'app')
                ->where('auth.user', null));
    }

    public function test_backoffice_login_is_an_inertia_page(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Auth/Login')
                ->where('area', 'admin')
                ->where('action', route('admin.login.store'))
                ->where('auth.area', 'admin')
                ->where('auth.user', null));
    }
}
