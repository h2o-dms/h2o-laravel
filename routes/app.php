<?php

use App\Http\Controllers\App\ContactController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\IntegrationController;
use App\Http\Controllers\App\LeadController;
use App\Http\Controllers\App\LeadNoteController;
use App\Http\Controllers\App\LeadVehicleController;
use App\Http\Controllers\App\SavedViewController;
use App\Http\Controllers\App\VehicleController;
use App\Http\Controllers\App\VehicleMotorcheckLookupController;
use App\Http\Controllers\App\ViewPreferenceController;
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

    Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('/leads/create', [LeadController::class, 'create'])->name('leads.create');
    Route::get('/leads/contact-matches', [LeadController::class, 'contactMatches'])
        ->name('leads.contact-matches');
    Route::get('/leads/vehicle-matches', [LeadController::class, 'vehicleMatches'])
        ->name('leads.vehicle-matches');
    Route::post('/leads', [LeadController::class, 'store'])->name('leads.store');
    Route::get('/leads/{lead}/edit', [LeadController::class, 'edit'])
        ->whereNumber('lead')
        ->name('leads.edit');
    Route::put('/leads/{lead}', [LeadController::class, 'update'])
        ->whereNumber('lead')
        ->name('leads.update');
    Route::patch('/leads/{lead}/close', [LeadController::class, 'close'])
        ->whereNumber('lead')
        ->name('leads.close');
    Route::patch('/leads/{lead}/convert', [LeadController::class, 'convert'])
        ->whereNumber('lead')
        ->name('leads.convert');
    Route::post('/leads/{lead}/vehicles', [LeadVehicleController::class, 'store'])
        ->whereNumber('lead')
        ->name('leads.vehicles.store');
    Route::delete('/leads/{lead}/vehicles/{leadVehicle}', [LeadVehicleController::class, 'destroy'])
        ->whereNumber(['lead', 'leadVehicle'])
        ->name('leads.vehicles.destroy');
    Route::post('/leads/{lead}/notes', [LeadNoteController::class, 'store'])
        ->whereNumber('lead')
        ->name('leads.notes.store');
    Route::delete('/leads/{lead}/notes/{note}', [LeadNoteController::class, 'destroy'])
        ->whereNumber(['lead', 'note'])
        ->name('leads.notes.destroy');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])
        ->whereNumber('lead')
        ->name('leads.show');

    Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
    Route::get('/vehicles/create', [VehicleController::class, 'create'])->name('vehicles.create');
    Route::get('/vehicles/supplier-matches', [VehicleController::class, 'supplierMatches'])
        ->name('vehicles.supplier-matches');
    Route::get('/vehicles/motorcheck-lookup', VehicleMotorcheckLookupController::class)
        ->name('vehicles.motorcheck-lookup');
    Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
    Route::get('/vehicles/{vehicle}/edit', [VehicleController::class, 'edit'])
        ->whereNumber('vehicle')
        ->name('vehicles.edit');
    Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])
        ->whereNumber('vehicle')
        ->name('vehicles.update');
    Route::patch('/vehicles/{vehicle}/archive', [VehicleController::class, 'archive'])
        ->whereNumber('vehicle')
        ->name('vehicles.archive');
    Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])
        ->whereNumber('vehicle')
        ->name('vehicles.show');

    Route::get('/manage/views', [SavedViewController::class, 'index'])->name('views.index');
    Route::post('/manage/views', [SavedViewController::class, 'store'])->name('views.store');
    Route::put('/manage/views/{savedView}', [SavedViewController::class, 'update'])
        ->whereNumber('savedView')
        ->name('views.update');
    Route::delete('/manage/views/{savedView}', [SavedViewController::class, 'destroy'])
        ->whereNumber('savedView')
        ->name('views.destroy');
    Route::put('/view-preference', [ViewPreferenceController::class, 'update'])->name('views.preference');

    Route::get('/manage/integrations', [IntegrationController::class, 'index'])
        ->name('integrations.index');
    Route::put('/manage/integrations/motorcheck', [IntegrationController::class, 'updateMotorcheck'])
        ->name('integrations.motorcheck.update');
    Route::put('/manage/integrations/xero', [IntegrationController::class, 'updateXero'])
        ->name('integrations.xero.update');
    Route::get('/manage/integrations/xero/connect', [IntegrationController::class, 'connectXero'])
        ->name('integrations.xero.connect');
    Route::get('/manage/integrations/xero/callback', [IntegrationController::class, 'xeroCallback'])
        ->name('integrations.xero.callback');
    Route::delete('/manage/integrations/xero', [IntegrationController::class, 'disconnectXero'])
        ->name('integrations.xero.disconnect');
});
