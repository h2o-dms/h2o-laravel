<?php

use App\Http\Controllers\App\DocuSignController;
use Illuminate\Support\Facades\Route;

Route::get('/integrations/docusign', [DocuSignController::class, 'index'])->name('docusign.index');
Route::get('/integrations/docusign/connect', [DocuSignController::class, 'connect'])->name('docusign.connect');
Route::get('/integrations/docusign/callback', [DocuSignController::class, 'callback'])->name('docusign.callback');
Route::delete('/integrations/docusign', [DocuSignController::class, 'disconnect'])->name('docusign.disconnect');
Route::post('/signatures/{type}/{source}', [DocuSignController::class, 'send'])->whereIn('type', ['simi', 'job_card'])->whereNumber('source')->name('signatures.send');
Route::post('/signatures/{envelope}/refresh', [DocuSignController::class, 'refresh'])->whereNumber('envelope')->name('signatures.refresh');
Route::get('/signatures/{envelope}/pdf', [DocuSignController::class, 'download'])->whereNumber('envelope')->name('signatures.pdf');
