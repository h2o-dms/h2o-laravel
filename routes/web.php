<?php

use App\Http\Controllers\NavigationIconController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/branding/icon', NavigationIconController::class)->name('branding.icon');

Route::get('/', function () {
    if (Auth::guard('web')->check()) {
        return redirect()->route('app.dashboard');
    }

    if (Auth::guard('admin')->check()) {
        return redirect()->route('admin.dashboard');
    }

    return redirect()->route('login');
});

require __DIR__.'/auth.php';
require __DIR__.'/app.php';
require __DIR__.'/admin.php';
