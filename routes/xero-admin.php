<?php

use App\Http\Controllers\Admin\XeroContactsController;
use Illuminate\Support\Facades\Route;

Route::get('/dealers/{dealer}/xero-contacts', [XeroContactsController::class, 'index'])->whereNumber('dealer')->name('dealers.xero-contacts');
Route::post('/dealers/{dealer}/xero-contacts', [XeroContactsController::class, 'run'])->whereNumber('dealer')->name('dealers.xero-contacts.run');
Route::post('/dealers/{dealer}/xero-contacts/import', [XeroContactsController::class, 'import'])->whereNumber('dealer')->name('dealers.xero-contacts.import');
