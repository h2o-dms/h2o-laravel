<?php

use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DealerController;
use App\Http\Controllers\Admin\InvoiceInboxController;
use App\Http\Controllers\Admin\DealerUserActivityController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\MailSettingController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\App\WorkshopHealthCheckSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'admin.access'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/users', UserController::class)->name('users.index');
    Route::get('/branding', [BrandingController::class, 'edit'])->name('branding.edit');
    Route::post('/branding/icon', [BrandingController::class, 'store'])->name('branding.store');
    Route::delete('/branding/icon', [BrandingController::class, 'destroy'])->name('branding.destroy');

    Route::get('/dealers', [DealerController::class, 'index'])->name('dealers.index');
    Route::get('/health-check-items', [WorkshopHealthCheckSettingsController::class, 'globalIndex'])->name('health-check-items.index');
    Route::post('/health-check-items/{item?}', [WorkshopHealthCheckSettingsController::class, 'storeGlobalItem'])->whereNumber('item')->name('health-check-items.store');
    Route::get('/dealers/create', [DealerController::class, 'create'])->name('dealers.create');
    Route::get('/dealers/{dealer}/activity', DealerUserActivityController::class)->whereNumber('dealer')->name('dealers.activity');
    Route::post('/dealers', [DealerController::class, 'store'])->name('dealers.store');
    Route::get('/dealers/{dealer}/edit', [DealerController::class, 'edit'])->whereNumber('dealer')->name('dealers.edit');
    Route::get('/dealers/{dealer}/invoice-inbox', [InvoiceInboxController::class, 'edit'])->whereNumber('dealer')->name('dealers.invoice-inbox.edit');
    Route::put('/dealers/{dealer}/invoice-inbox', [InvoiceInboxController::class, 'update'])->whereNumber('dealer')->name('dealers.invoice-inbox.update');
    Route::put('/dealers/{dealer}', [DealerController::class, 'update'])->whereNumber('dealer')->name('dealers.update');
    Route::patch('/dealers/{dealer}/archive', [DealerController::class, 'archive'])->whereNumber('dealer')->name('dealers.archive');
    Route::patch('/dealers/{dealer}/restore', [DealerController::class, 'restore'])->whereNumber('dealer')->name('dealers.restore');
    Route::post('/dealers/{dealer}/users/{user}/impersonate', [ImpersonationController::class, 'store'])
        ->whereNumber(['dealer', 'user'])
        ->name('dealers.impersonate');

    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
    Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
    Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->whereNumber('plan')->name('plans.edit');
    Route::put('/plans/{plan}', [PlanController::class, 'update'])->whereNumber('plan')->name('plans.update');

    Route::get('/email-settings', [MailSettingController::class, 'edit'])->name('mail-settings.edit');
    Route::put('/email-settings', [MailSettingController::class, 'update'])->name('mail-settings.update');
    Route::put('/email-settings/dealer-welcome', [MailSettingController::class, 'updateDealerWelcome'])->name('mail-settings.dealer-welcome.update');
    Route::get('/email-settings/dealer-welcome/preview', [MailSettingController::class, 'previewDealerWelcome'])->name('mail-settings.dealer-welcome.preview');
    require __DIR__.'/admin-rebuild.php';
    require __DIR__.'/xero-admin.php';
});
