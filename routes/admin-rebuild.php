<?php

use App\Http\Controllers\Admin\CatalogueController;
use App\Http\Controllers\Admin\DealerImportController;
use Illuminate\Support\Facades\Route;

Route::get('/catalogue', [CatalogueController::class, 'index'])->name('catalogue.index');
Route::post('/catalogue/aprs', [CatalogueController::class, 'saveApr'])->name('catalogue.aprs.store');
Route::put('/catalogue/aprs/{apr}', [CatalogueController::class, 'saveApr'])->whereNumber('apr')->name('catalogue.aprs.update');
Route::post('/catalogue/models', [CatalogueController::class, 'saveModel'])->name('catalogue.models.store');
Route::put('/catalogue/models/{model}', [CatalogueController::class, 'saveModel'])->whereNumber('model')->name('catalogue.models.update');
Route::put('/catalogue/types', [CatalogueController::class, 'saveTypes'])->name('catalogue.types.update');
Route::get('/dealer-imports', [DealerImportController::class, 'index'])->name('dealer-imports.index');
Route::post('/dealer-imports', [DealerImportController::class, 'store'])->name('dealer-imports.store');
Route::get('/dealer-imports/{import}', [DealerImportController::class, 'show'])->whereNumber('import')->name('dealer-imports.show');
Route::post('/dealer-imports/{import}/execute', [DealerImportController::class, 'execute'])->whereNumber('import')->name('dealer-imports.execute');
Route::delete('/dealer-imports/{import}', [DealerImportController::class, 'cancel'])->whereNumber('import')->name('dealer-imports.cancel');
