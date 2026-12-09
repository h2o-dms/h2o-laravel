<?php

use App\Http\Controllers\App\VehiclePurchaseXeroController;
use App\Http\Controllers\App\XeroContactSyncController;
use App\Http\Controllers\App\XeroSyncController;
use App\Http\Controllers\App\XeroMappingsController;
use Illuminate\Support\Facades\Route;

Route::get('/manage/xero/catalogue/view', [XeroMappingsController::class, 'catalogue'])->name('xero.catalogue.view');
Route::get('/manage/xero/mappings', [XeroMappingsController::class, 'index'])->name('xero.mappings');
Route::get('/manage/xero/mappings/data', [XeroMappingsController::class, 'data'])->name('xero.mappings.data');
Route::put('/manage/xero/mappings', [XeroMappingsController::class, 'update'])->name('xero.mappings.update');

Route::post('/manage/xero/workflow/{type}/{id}', [XeroSyncController::class, 'sendFromWorkflow'])
    ->whereIn('type', ['vehicle', 'document', 'deposit'])->whereNumber('id')->middleware('signed:relative')->name('xero.workflow.send');
Route::get('/manage/xero/documents/{document}/pdf', [XeroSyncController::class, 'documentPdf'])->whereNumber('document')->name('xero.documents.pdf');
Route::get('/manage/xero/tracking', [XeroSyncController::class, 'tracking'])->name('xero.tracking');
Route::get('/manage/xero/syncs/{sync}/pdf', [XeroSyncController::class, 'pdf'])->whereNumber('sync')->name('xero.pdf');
Route::get('/manage/xero/contact-settings', [XeroContactSyncController::class, 'settings'])->name('xero.contact-settings');
Route::put('/manage/xero/contact-settings', [XeroContactSyncController::class, 'update'])->name('xero.contact-settings.update');
Route::post('/manage/xero/contacts/{contact}/sync', [XeroContactSyncController::class, 'send'])->whereNumber('contact')->name('xero.contacts.sync');
Route::get('/vehicles/{vehicle}/purchase-bill', [VehiclePurchaseXeroController::class, 'show'])->whereNumber('vehicle')->name('vehicles.purchase-bill.show');
Route::post('/vehicles/{vehicle}/purchase-bill', [VehiclePurchaseXeroController::class, 'store'])->whereNumber('vehicle')->name('vehicles.purchase-bill.store');
Route::post('/vehicles/{vehicle}/purchase-bill/send', [VehiclePurchaseXeroController::class, 'send'])->whereNumber('vehicle')->name('vehicles.purchase-bill.send');
Route::post('/vehicles/{vehicle}/purchase-bill/inspect', [VehiclePurchaseXeroController::class, 'inspect'])->whereNumber('vehicle')->name('vehicles.purchase-bill.inspect');
Route::post('/vehicles/{vehicle}/purchase-bill/verify-existing', [VehiclePurchaseXeroController::class, 'verify'])->whereNumber('vehicle')->name('vehicles.purchase-bill.verify');
Route::get('/vehicles/{vehicle}/purchase-bill/catalogue', [VehiclePurchaseXeroController::class, 'catalogue'])->whereNumber('vehicle')->name('vehicles.purchase-bill.catalogue');
Route::get('/vehicles/{vehicle}/purchase-bill/tracking', [VehiclePurchaseXeroController::class, 'tracking'])->whereNumber('vehicle')->name('vehicles.purchase-bill.tracking');
