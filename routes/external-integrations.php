<?php

use App\Http\Controllers\App\DealerApiSettingsController;
use App\Http\Controllers\App\GowanController;
use Illuminate\Support\Facades\Route;

Route::get('/manage/integrations/api', [DealerApiSettingsController::class, 'index'])->name('integrations.api.index');
Route::put('/manage/integrations/api', [DealerApiSettingsController::class, 'update'])->name('integrations.api.update');
Route::post('/manage/integrations/api/key', [DealerApiSettingsController::class, 'rotate'])->middleware('throttle:10,1')->name('integrations.api.key');

Route::get('/manage/integrations/gowan', [GowanController::class, 'index'])->name('integrations.gowan.index');
Route::put('/manage/integrations/gowan', [GowanController::class, 'update'])->name('integrations.gowan.update');
Route::post('/manage/integrations/gowan/exports', [GowanController::class, 'store'])->name('integrations.gowan.store');
Route::get('/manage/integrations/gowan/exports/{export}', [GowanController::class, 'download'])->whereNumber('export')->name('integrations.gowan.download');
Route::post('/manage/integrations/gowan/exports/{export}/send', [GowanController::class, 'send'])->whereNumber('export')->name('integrations.gowan.send');

Route::post('/manage/integrations/api/lovable', [DealerApiSettingsController::class, 'lovable'])->middleware('throttle:10,1')->name('integrations.api.lovable');
