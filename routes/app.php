<?php

use App\Http\Controllers\App\ContactController;
use App\Http\Controllers\App\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'app.access', 'dealer.context'])->prefix('app')->name('app.')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::get('/contacts/create', [ContactController::class, 'create'])->name('contacts.create');
    Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
    Route::get('/contacts/{contact}/edit', [ContactController::class, 'edit'])
        ->whereNumber('contact')
        ->name('contacts.edit');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])
        ->whereNumber('contact')
        ->name('contacts.update');
    Route::patch('/contacts/{contact}/archive', [ContactController::class, 'archive'])
        ->whereNumber('contact')
        ->name('contacts.archive');
    Route::patch('/contacts/{contact}/restore', [ContactController::class, 'restore'])
        ->whereNumber('contact')
        ->name('contacts.restore');
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])
        ->whereNumber('contact')
        ->name('contacts.show');
});
