<?php

use App\Http\Controllers\App\VehiclePurchaseXeroController;
use App\Http\Controllers\App\XeroContactSyncController;
use App\Http\Controllers\App\XeroSyncController;
use Illuminate\Support\Facades\Route;

Route::get('/manage/xero/documents/{document}/pdf', [XeroSyncController::class, 'documentPdf'])->whereNumber('document')->name('xero.documents.pdf');
Route::get('/manage/xero/tracking', [XeroSyncController::class, 'tracking'])->name('xero.tracking');
Route::get('/manage/xero/syncs/{sync}/pdf', [XeroSyncController::class, 'pdf'])->whereNumber('sync')->name('xero.pdf');
Route::get('/manage/xero/contact-settings', [XeroContactSyncController::class, 'settings'])->name('xero.contact-settings');
Route::put('/manage/xero/contact-settings', [XeroContactSyncController::class, 'update'])->name('xero.contact-settings.update');
Route::post('/manage/xero/contacts/{contact}/sync', [XeroContactSyncController::class, 'send'])->whereNumber('contact')->name('xero.contacts.sync');
Route::get('/vehicles/{vehicle}/purchase-bill', [VehiclePurchaseXeroController::class, 'show'])->whereNumber('vehicle')->name('vehicles.purchase-bill.show');
Route::post('/vehicles/{vehicle}/purchase-bill', [VehiclePurchaseXeroController::class, 'store'])->whereNumber('vehicle')->name('vehicles.purchase-bill.store');
