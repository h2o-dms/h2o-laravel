<?php

use App\Http\Controllers\DealerExternalApiController;
use App\Http\Middleware\AuthenticateDealerApi;
use App\Models\DealerApiCredential;
use Illuminate\Support\Facades\Route;

Route::middleware(AuthenticateDealerApi::class)->group(function (): void {
    Route::post('/', [DealerExternalApiController::class, 'legacy'])->name('dealer-api.legacy');
    Route::get('/v1/{resource}', [DealerExternalApiController::class, 'index'])
        ->whereIn('resource', DealerApiCredential::SCOPES)->name('dealer-api.index');
});
Route::get('/v1/media/{credential}/{version}/{vehicle}/{filename}', [DealerExternalApiController::class, 'photo'])
    ->whereNumber(['credential', 'vehicle'])->middleware(['signed', 'throttle:120,1'])->name('dealer-api.photo');
