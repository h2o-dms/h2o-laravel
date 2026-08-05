<?php

use App\Http\Controllers\App\ContactController;
use App\Http\Controllers\App\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'app.access', 'dealer.context'])->prefix('app')->name('app.')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])
        ->whereNumber('contact')
        ->name('contacts.show');
});
