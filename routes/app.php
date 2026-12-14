<?php

use App\Http\Controllers\Admin\ImpersonationController as AdminImpersonationController;
use App\Http\Controllers\App\AppliedCostController;
use App\Http\Controllers\App\AutomationController;
use App\Http\Controllers\App\BrowserPushController;
use App\Http\Controllers\App\ContactController;
use App\Http\Controllers\App\ContactDepositController;
use App\Http\Controllers\App\ContactWorkspaceController;
use App\Http\Controllers\App\ConversationAttachmentController;
use App\Http\Controllers\App\ConversationController;
use App\Http\Controllers\App\ConversationMessageController;
use App\Http\Controllers\App\CorrespondenceController;
use App\Http\Controllers\App\CostController;
use App\Http\Controllers\App\CustomFieldController;
use App\Http\Controllers\App\CustomFieldGroupController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\DealerInfoAssetController;
use App\Http\Controllers\App\DealerInfoController;
use App\Http\Controllers\App\DealerVehicleCatalogueController;
use App\Http\Controllers\App\DealerWorkshopController;
use App\Http\Controllers\App\EmailTemplateController;
use App\Http\Controllers\App\FinancialDocumentController;
use App\Http\Controllers\App\GlobalSearchController;
use App\Http\Controllers\App\IntegrationController;
use App\Http\Controllers\App\InvoicePdfController;
use App\Http\Controllers\App\IncomingInvoiceController;
use App\Http\Controllers\App\JobCardController;
use App\Http\Controllers\App\JobCardDocumentController;
use App\Http\Controllers\App\JobCardHealthCheckController;
use App\Http\Controllers\App\WorkshopHealthCheckSettingsController;
use App\Http\Controllers\App\JobCardMaintenanceController;
use App\Http\Controllers\App\JobCardPipelineController;
use App\Http\Controllers\App\JobCardTemplateController;
use App\Http\Controllers\App\KeyboardController;
use App\Http\Controllers\App\LeadBoardController;
use App\Http\Controllers\App\LeadController;
use App\Http\Controllers\App\LeadDocumentController;
use App\Http\Controllers\App\LeadNoteController;
use App\Http\Controllers\App\LeadVehicleController;
use App\Http\Controllers\App\OverheadController;
use App\Http\Controllers\App\OverheadDocumentController;
use App\Http\Controllers\App\PartController;
use App\Http\Controllers\App\PartPurchaseController;
use App\Http\Controllers\App\PartSaleController;
use App\Http\Controllers\App\PaymentPartnerController;
use App\Http\Controllers\App\PerformanceDashboardController;
use App\Http\Controllers\App\ProfileController;
use App\Http\Controllers\App\ProfitLossController;
use App\Http\Controllers\App\QuoteController;
use App\Http\Controllers\App\QuoteDocumentController;
use App\Http\Controllers\App\QuoteTemplateController;
use App\Http\Controllers\App\QuoteWorkflowController;
use App\Http\Controllers\App\ReminderController;
use App\Http\Controllers\App\ReportController;
use App\Http\Controllers\App\ReportExportController;
use App\Http\Controllers\App\SaleDepositController;
use App\Http\Controllers\App\SavedViewController;
use App\Http\Controllers\App\SchedulerController;
use App\Http\Controllers\App\SoldStockController;
use App\Http\Controllers\App\StockCheckController;
use App\Http\Controllers\App\StockListController;
use App\Http\Controllers\App\TargetController;
use App\Http\Controllers\App\TechnicianHoursController;
use App\Http\Controllers\App\TechnicianJobCardController;
use App\Http\Controllers\App\TechnicianJobCardTimerController;
use App\Http\Controllers\App\UploaderController;
use App\Http\Controllers\App\UserController;
use App\Http\Controllers\App\UserNotificationController;
use App\Http\Controllers\App\VatRateController;
use App\Http\Controllers\App\VehicleCategoryController;
use App\Http\Controllers\App\VehicleController;
use App\Http\Controllers\App\VehicleDemoController;
use App\Http\Controllers\App\VehicleDocumentController;
use App\Http\Controllers\App\VehicleMotorcheckLookupController;
use App\Http\Controllers\App\VehicleNoteController;
use App\Http\Controllers\App\VehiclePhotoController;
use App\Http\Controllers\App\VehiclePriceCheckerController;
use App\Http\Controllers\App\VehicleSaleController;
use App\Http\Controllers\App\VehicleSaleDocumentController;
use App\Http\Controllers\App\VehicleWebsiteController;
use App\Http\Controllers\App\ViewPreferenceController;
use App\Http\Controllers\App\Vrt17Controller;
use App\Http\Controllers\App\WorkCategoryController;
use App\Http\Controllers\App\XeroSyncController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'auth.session', 'app.access', 'dealer.context', 'technician.scope'])->prefix('app')->name('app.')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/search', GlobalSearchController::class)->name('global-search');
    Route::get('/correspondence/{type}/{id}', [CorrespondenceController::class, 'show'])->whereNumber('id')->name('correspondence.show');
    Route::post('/correspondence/{type}/{id}', [CorrespondenceController::class, 'send'])->middleware('throttle:10,1')->whereNumber('id')->name('correspondence.send');
    Route::get('/invoice-pdf/batch', [InvoicePdfController::class, 'batch'])->name('invoice-pdf.batch');
    Route::get('/invoice-pdf/{type}/{id}', [InvoicePdfController::class, 'show'])->whereNumber('id')->name('invoice-pdf.show');
    Route::get('/dashboard-2', PerformanceDashboardController::class)->name('dashboard.performance');
    Route::get('/dashboard-2/settings', [PerformanceDashboardController::class, 'settings'])->name('dashboard.settings');
    Route::put('/dashboard-2/settings', [PerformanceDashboardController::class, 'saveSettings'])->name('dashboard.settings.update');
    Route::get('/manage/custom-field-groups', [CustomFieldGroupController::class, 'index'])->name('custom-field-groups.index');
    Route::post('/manage/custom-field-groups', [CustomFieldGroupController::class, 'store'])->name('custom-field-groups.store');
    Route::put('/manage/custom-field-groups/{group}', [CustomFieldGroupController::class, 'update'])->whereNumber('group')->name('custom-field-groups.update');
    Route::get('/manage/vehicle-categories/{vehicleCategory}/history', [VehicleCategoryController::class, 'history'])->whereNumber('vehicleCategory')->name('vehicle-categories.history');
    Route::get('/profit-loss', [ProfitLossController::class, 'index'])->name('profit-loss.index');
    Route::get('/profit-loss/export', [ProfitLossController::class, 'export'])->name('profit-loss.export');
    Route::get('/manage/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/manage/reports/create', [ReportController::class, 'create'])->name('reports.create');
    Route::post('/manage/reports', [ReportController::class, 'store'])->name('reports.store');
    Route::get('/manage/reports/{report}/edit', [ReportController::class, 'edit'])->whereNumber('report')->name('reports.edit');
    Route::put('/manage/reports/{report}', [ReportController::class, 'update'])->whereNumber('report')->name('reports.update');
    Route::delete('/manage/reports/{report}', [ReportController::class, 'archive'])->whereNumber('report')->name('reports.archive');
    Route::get('/manage/reports/{report}/export', [ReportController::class, 'export'])->whereNumber('report')->name('reports.export');
    Route::post('/manage/reports/{report}/export', [ReportExportController::class, 'store'])->whereNumber('report')->middleware('throttle:10,1')->name('reports.exports.store');
    Route::get('/manage/report-exports/{export}', [ReportExportController::class, 'show'])->whereUuid('export')->name('report-exports.show');
    Route::get('/manage/report-exports/{export}/download', [ReportExportController::class, 'download'])->whereUuid('export')->name('report-exports.download');
    Route::get('/manage/reports/{report}/print', [ReportController::class, 'print'])->whereNumber('report')->name('reports.print');
    Route::get('/manage/reports/{report}/vrt17', [Vrt17Controller::class, 'show'])->whereNumber('report')->name('reports.vrt17');
    Route::get('/manage/reports/{report}', [ReportController::class, 'show'])->whereNumber('report')->name('reports.show');
    Route::get('/manage/automations', [AutomationController::class, 'index'])->name('automations.index');
    Route::get('/manage/automations/create', [AutomationController::class, 'create'])->name('automations.create');
    Route::post('/manage/automations', [AutomationController::class, 'store'])->name('automations.store');
    Route::get('/manage/automations/{automation}/edit', [AutomationController::class, 'edit'])->whereNumber('automation')->name('automations.edit');
    Route::put('/manage/automations/{automation}', [AutomationController::class, 'update'])->whereNumber('automation')->name('automations.update');
    Route::delete('/manage/automations/{automation}', [AutomationController::class, 'archive'])->whereNumber('automation')->name('automations.archive');
    Route::post('/impersonation/stop', [AdminImpersonationController::class, 'destroy'])
        ->name('impersonation.stop');

    Route::get('/reminders', [ReminderController::class, 'index'])->name('reminders.index');
    Route::get('/reminders/linked-matches', [ReminderController::class, 'linkedMatches'])->name('reminders.linked-matches');
    Route::post('/reminders', [ReminderController::class, 'store'])->name('reminders.store');
    Route::put('/reminders/{reminder}', [ReminderController::class, 'update'])->whereNumber('reminder')->name('reminders.update');
    Route::patch('/reminders/{reminder}/complete', [ReminderController::class, 'complete'])->whereNumber('reminder')->name('reminders.complete');
    Route::patch('/reminders/{reminder}/archive', [ReminderController::class, 'archive'])->whereNumber('reminder')->name('reminders.archive');

    Route::get('/notifications/browser-push', [BrowserPushController::class, 'show']);
    Route::post('/notifications/browser-push', [BrowserPushController::class, 'store'])->middleware('throttle:15,1,browser-push:');
    Route::delete('/notifications/browser-push', [BrowserPushController::class, 'destroy']);
    Route::get('/notifications', [UserNotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all', [UserNotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('/notifications/{notification}/read', [UserNotificationController::class, 'read'])->whereNumber('notification')->name('notifications.read');

    Route::get('/chat', [ConversationController::class, 'index'])->name('chat.index');
    Route::post('/chat/conversations', [ConversationController::class, 'store'])->name('conversations.store');
    Route::get('/chat/conversations/{conversation}/messages', [ConversationController::class, 'messages'])->whereNumber('conversation')->name('conversations.messages');
    Route::post('/chat/conversations/{conversation}/messages', [ConversationMessageController::class, 'store'])->whereNumber('conversation')->name('conversation-messages.store');
    Route::patch('/chat/conversations/{conversation}/read', [ConversationController::class, 'read'])->whereNumber('conversation')->name('conversations.read');
    Route::delete('/chat/conversations/{conversation}/leave', [ConversationController::class, 'leave'])->whereNumber('conversation')->name('conversations.leave');
    Route::get('/chat/attachments/{attachment}', [ConversationAttachmentController::class, 'show'])->whereNumber('attachment')->name('conversation-attachments.show');
    Route::get('/service/job-cards/export.xlsx', [JobCardController::class, 'index'])->defaults('excel', true)->name('job-cards.excel');
    Route::get('/service/job-cards', [JobCardController::class, 'index'])->name('job-cards.index');
    Route::patch('/service/job-cards/{jobCard}/archive', [JobCardMaintenanceController::class, 'archive'])->whereNumber('jobCard')->name('job-cards.archive');
    Route::post('/service/job-cards/{jobCard}/time', [JobCardMaintenanceController::class, 'saveTime'])->whereNumber('jobCard')->name('job-cards.time.store');
    Route::put('/service/job-cards/{jobCard}/time/{timeLog}', [JobCardMaintenanceController::class, 'saveTime'])->whereNumber(['jobCard', 'timeLog'])->name('job-cards.time.update');
    Route::delete('/service/job-cards/{jobCard}/time/{timeLog}', [JobCardMaintenanceController::class, 'deleteTime'])->whereNumber(['jobCard', 'timeLog'])->name('job-cards.time.destroy');
    Route::get('/service/scheduler', [SchedulerController::class, 'index'])->name('scheduler.index');
    Route::get('/service/scheduler/job-matches', [SchedulerController::class, 'jobMatches'])
        ->name('scheduler.job-matches');
    Route::post('/service/scheduler', [SchedulerController::class, 'store'])->name('scheduler.store');
    Route::post('/service/scheduler/{scheduleEntry}/booking-email', [SchedulerController::class, 'bookingEmail'])->whereNumber('scheduleEntry')->name('scheduler.booking-email');
    Route::put('/service/scheduler/{scheduleEntry}', [SchedulerController::class, 'update'])
        ->whereNumber('scheduleEntry')->name('scheduler.update');
    Route::delete('/service/scheduler/{scheduleEntry}', [SchedulerController::class, 'destroy'])
        ->whereNumber('scheduleEntry')->name('scheduler.destroy');
    Route::get('/service/job-cards/create', [JobCardController::class, 'create'])->name('job-cards.create');
    Route::get('/manage/job-card-templates', [JobCardTemplateController::class, 'index'])->name('job-card-templates.index');
    Route::get('/manage/health-checks', [WorkshopHealthCheckSettingsController::class, 'index'])->name('health-checks.index');
    Route::post('/manage/health-checks/{check?}', [WorkshopHealthCheckSettingsController::class, 'storeCheck'])->whereNumber('check')->name('health-checks.store');
    Route::post('/manage/health-check-items/{item?}', [WorkshopHealthCheckSettingsController::class, 'storeItem'])->whereNumber('item')->name('health-check-items.store');
    Route::prefix('/service/job-cards/{jobCard}/health-check')->where(['jobCard' => '[0-9]+'])->name('job-cards.health-check.')->group(function (): void {
        Route::get('/', [JobCardHealthCheckController::class, 'show'])->name('show');
        Route::post('/', [JobCardHealthCheckController::class, 'assign'])->name('store');
        Route::put('/', [JobCardHealthCheckController::class, 'update'])->name('update');
        Route::delete('/', [JobCardHealthCheckController::class, 'remove'])->name('destroy');
        Route::get('/pdf', [JobCardHealthCheckController::class, 'pdf'])->name('pdf');
        Route::post('/items/{item}', [JobCardHealthCheckController::class, 'upload'])->whereNumber('item')->name('upload');
        Route::get('/items/{item}/{filename}', [JobCardHealthCheckController::class, 'download'])->whereNumber('item')->name('download');
        Route::delete('/items/{item}/{filename}', [JobCardHealthCheckController::class, 'removeAttachment'])->whereNumber('item')->name('remove-attachment');
    });
    Route::get('/manage/work-categories', [WorkCategoryController::class, 'index'])->name('work-categories.index');
    Route::post('/manage/work-categories', [WorkCategoryController::class, 'store'])->name('work-categories.store');
    Route::put('/manage/work-categories/{category}', [WorkCategoryController::class, 'store'])->whereNumber('category')->name('work-categories.update');
    Route::post('/manage/job-card-templates', [JobCardTemplateController::class, 'store'])->name('job-card-templates.store');
    Route::put('/manage/job-card-templates/{template}', [JobCardTemplateController::class, 'store'])->whereNumber('template')->name('job-card-templates.update');
    Route::get('/service/job-card-templates/{template}', [JobCardTemplateController::class, 'show'])->whereNumber('template')->name('job-card-templates.show');
    Route::post('/service/job-cards/{jobCard}/template', [JobCardTemplateController::class, 'fromJob'])->whereNumber('jobCard')->name('job-card-templates.from-job');
    Route::get('/service/job-cards/contact-matches', [JobCardController::class, 'contactMatches'])
        ->name('job-cards.contact-matches');
    Route::get('/service/job-cards/vehicle-matches', [JobCardController::class, 'vehicleMatches'])
        ->name('job-cards.vehicle-matches');
    Route::get('/service/job-cards/item-matches', [JobCardController::class, 'itemMatches'])
        ->name('job-cards.item-matches');
    Route::post('/service/job-cards', [JobCardController::class, 'store'])->name('job-cards.store');
    Route::get('/service/job-cards/{jobCard}/edit', [JobCardController::class, 'edit'])
        ->whereNumber('jobCard')->name('job-cards.edit');
    Route::put('/service/job-cards/{jobCard}', [JobCardController::class, 'update'])
        ->whereNumber('jobCard')->name('job-cards.update');
    Route::get('/service/job-cards/{jobCard}', [JobCardController::class, 'show'])
        ->whereNumber('jobCard')->name('job-cards.show');
    Route::patch('/service/job-cards/{jobCard}/send-to-technician', [JobCardController::class, 'sendToTechnician'])
        ->whereNumber('jobCard')->name('job-cards.send-to-technician');
    Route::patch('/service/job-cards/{jobCard}/submit-for-approval', [JobCardController::class, 'submitForApproval'])
        ->whereNumber('jobCard')->name('job-cards.submit-for-approval');
    Route::patch('/service/job-cards/{jobCard}/return-to-active', [JobCardController::class, 'returnToActive'])
        ->whereNumber('jobCard')->name('job-cards.return-to-active');
    Route::post('/service/job-cards/{jobCard}/close', [JobCardController::class, 'close'])
        ->whereNumber('jobCard')->name('job-cards.close');
    Route::post('/service/job-cards/{jobCard}/credit-notes', [JobCardController::class, 'creditNote'])
        ->whereNumber('jobCard')->name('job-cards.credit-notes.store');
    Route::get('/service/job-cards/{jobCard}/print', [JobCardController::class, 'print'])
        ->whereNumber('jobCard')->name('job-cards.print');
    Route::get('/service/job-cards/{jobCard}/estimate', [JobCardController::class, 'printEstimate'])
        ->whereNumber('jobCard')->name('job-cards.print-estimate');
    Route::post('/service/job-cards/{jobCard}/email-estimate', [JobCardController::class, 'emailEstimate'])
        ->whereNumber('jobCard')->name('job-cards.email-estimate');
    Route::post('/service/job-cards/{jobCard}/documents', [JobCardDocumentController::class, 'store'])
        ->whereNumber('jobCard')->name('job-cards.documents.store');
    Route::get('/service/job-cards/{jobCard}/documents/{document}', [JobCardDocumentController::class, 'download'])
        ->whereNumber(['jobCard', 'document'])->name('job-cards.documents.download');
    Route::delete('/service/job-cards/{jobCard}/documents/{document}', [JobCardDocumentController::class, 'destroy'])
        ->whereNumber(['jobCard', 'document'])->name('job-cards.documents.destroy');

    Route::get('/technician/job-cards', [TechnicianJobCardController::class, 'index'])
        ->name('technician.job-cards.index');
    Route::get('/technician/job-cards/{jobCard}', [TechnicianJobCardController::class, 'show'])
        ->whereNumber('jobCard')->name('technician.job-cards.show');
    Route::put('/technician/job-cards/{jobCard}', [TechnicianJobCardController::class, 'update'])
        ->whereNumber('jobCard')->name('technician.job-cards.update');
    Route::patch('/technician/job-cards/{jobCard}/timer', TechnicianJobCardTimerController::class)
        ->whereNumber('jobCard')->name('technician.job-cards.timer');

    Route::get('/sold-stock/export.xlsx', SoldStockController::class)->defaults('excel', true)->name('sold-stock.excel');
    Route::get('/sold-stock', SoldStockController::class)->name('sold-stock.index');
    Route::get('/vehicle-sales/customer-matches', [VehicleSaleController::class, 'customerMatches'])
        ->name('vehicle-sales.customer-matches');
    Route::post('/vehicles/{vehicle}/sale/financial-preview', [VehicleSaleController::class, 'financialPreview'])
        ->whereNumber('vehicle')->name('vehicle-sales.financial-preview');
    Route::get('/vehicles/{vehicle}/sale', [VehicleSaleController::class, 'create'])
        ->whereNumber('vehicle')->name('vehicle-sales.create');
    Route::post('/vehicles/{vehicle}/sale', [VehicleSaleController::class, 'store'])
        ->whereNumber('vehicle')->name('vehicle-sales.store');
    Route::get('/vehicle-sales/{sale}/edit', [VehicleSaleController::class, 'edit'])
        ->whereNumber('sale')->name('vehicle-sales.edit');
    Route::put('/vehicle-sales/{sale}', [VehicleSaleController::class, 'update'])
        ->whereNumber('sale')->name('vehicle-sales.update');
    Route::post('/vehicle-sales/{sale}/credit-notes', [VehicleSaleController::class, 'creditNote'])
        ->whereNumber('sale')->name('vehicle-sales.credit-notes.store');
    Route::post('/vehicle-sales/{sale}/cancel', [VehicleSaleController::class, 'cancel'])
        ->whereNumber('sale')->name('vehicle-sales.cancel');
    Route::get('/vehicle-sales/{sale}', [VehicleSaleController::class, 'show'])
        ->whereNumber('sale')->name('vehicle-sales.show');
    Route::post('/vehicle-sales/{sale}/deposits', [SaleDepositController::class, 'store'])->whereNumber('sale')->name('vehicle-sales.deposits.store');
    Route::get('/vehicle-sales/{sale}/sales-sheet', [VehicleSaleDocumentController::class, 'salesSheet'])
        ->whereNumber('sale')->name('vehicle-sales.sales-sheet');
    Route::get('/vehicle-sales/{sale}/simi', [VehicleSaleDocumentController::class, 'simi'])
        ->whereNumber('sale')->name('vehicle-sales.simi');
    Route::post('/vehicle-sales/{sale}/simi/email', [VehicleSaleDocumentController::class, 'emailSimi'])
        ->middleware('throttle:5,1')->whereNumber('sale')->name('vehicle-sales.simi.email');
    Route::get('/contacts/export.xlsx', [ContactController::class, 'index'])->defaults('excel', true)->name('contacts.excel');
    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::get('/contacts/matches', [ContactWorkspaceController::class, 'matches'])->name('contacts.matches');
    Route::get('/contacts/{contact}/vehicles', [ContactWorkspaceController::class, 'vehicles'])->whereNumber('contact')->name('contacts.vehicles');
    Route::post('/contacts/{contact}/merge', [ContactWorkspaceController::class, 'merge'])->whereNumber('contact')->name('contacts.merge');
    Route::post('/contacts/{contact}/notes', [ContactWorkspaceController::class, 'note'])->whereNumber('contact')->name('contacts.notes.store');
    Route::post('/contacts/{contact}/mailshot', [ContactController::class, 'recordMailshot'])->whereNumber('contact')->name('contacts.mailshot.store');
    Route::delete('/contacts/{contact}/notes/{note}', [ContactWorkspaceController::class, 'deleteNote'])->whereNumber(['contact', 'note'])->name('contacts.notes.destroy');
    Route::post('/contacts/{contact}/links', [ContactWorkspaceController::class, 'link'])->whereNumber('contact')->name('contacts.links.store');
    Route::delete('/contacts/{contact}/links/{link}', [ContactWorkspaceController::class, 'unlink'])->whereNumber(['contact', 'link'])->name('contacts.links.destroy');
    Route::get('/contacts/create', [ContactController::class, 'create'])->name('contacts.create');
    Route::post('/contacts/{contact}/deposits', [ContactDepositController::class, 'store'])
        ->whereNumber('contact')->name('contacts.deposits.store');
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
    Route::get('/leads/board', [LeadBoardController::class, 'index'])->name('leads.board');
    Route::post('/leads/board/pipelines', [LeadBoardController::class, 'saveStage'])->name('leads.board.pipelines.store');
    Route::patch('/leads/board/pipelines/order', [LeadBoardController::class, 'reorder'])->name('leads.board.pipelines.order');
    Route::patch('/leads/board/pipelines/{stage}', [LeadBoardController::class, 'saveStage'])->whereNumber('stage')->name('leads.board.pipelines.update');
    Route::delete('/leads/board/pipelines/{stage}', [LeadBoardController::class, 'deleteStage'])->whereNumber('stage')->name('leads.board.pipelines.destroy');
    Route::patch('/leads/{lead}/pipeline', [LeadBoardController::class, 'move'])->whereNumber('lead')->name('leads.board.move');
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
    Route::post('/leads/{lead}/documents', [LeadDocumentController::class, 'store'])
        ->whereNumber('lead')
        ->name('leads.documents.store');
    Route::get('/leads/{lead}/documents/{document}', [LeadDocumentController::class, 'download'])
        ->whereNumber(['lead', 'document'])
        ->name('leads.documents.download');
    Route::delete('/leads/{lead}/documents/{document}', [LeadDocumentController::class, 'destroy'])
        ->whereNumber(['lead', 'document'])
        ->name('leads.documents.destroy');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])
        ->whereNumber('lead')
        ->name('leads.show');

    Route::get('/quotes', [QuoteController::class, 'index'])->name('quotes.index');
    Route::get('/quotes/create', [QuoteController::class, 'create'])->name('quotes.create');
    Route::get('/quotes/lead-matches', [QuoteController::class, 'leadMatches'])
        ->name('quotes.lead-matches');
    Route::get('/quotes/customer-matches', [QuoteWorkflowController::class, 'contactMatches'])->name('quotes.customer-matches');
    Route::get('/quotes/item-matches', [QuoteController::class, 'itemMatches'])
        ->name('quotes.item-matches');
    Route::post('/quotes', [QuoteController::class, 'store'])->name('quotes.store');
    Route::post('/quotes/{quote}/copy', [QuoteWorkflowController::class, 'copy'])
        ->whereNumber('quote')->name('quotes.copy');
    Route::post('/quotes/{quote}/convert', [QuoteWorkflowController::class, 'convert'])
        ->whereNumber('quote')->name('quotes.convert');
    Route::patch('/quotes/{quote}/contact', [QuoteWorkflowController::class, 'linkContact'])
        ->whereNumber('quote')->name('quotes.contact');
    Route::get('/quotes/{quote}/contact-matches', [QuoteWorkflowController::class, 'contactMatches'])
        ->whereNumber('quote')->name('quotes.contact-matches');
    Route::post('/quotes/templates', [QuoteTemplateController::class, 'store'])
        ->name('quotes.templates.store');
    Route::delete('/quotes/templates/{quoteTemplate}', [QuoteTemplateController::class, 'destroy'])
        ->whereNumber('quoteTemplate')
        ->name('quotes.templates.destroy');
    Route::get('/quotes/{quote}/edit', [QuoteController::class, 'edit'])
        ->whereNumber('quote')
        ->name('quotes.edit');
    Route::put('/quotes/{quote}', [QuoteController::class, 'update'])
        ->whereNumber('quote')
        ->name('quotes.update');
    Route::post('/quotes/{quote}/documents', [QuoteDocumentController::class, 'store'])
        ->whereNumber('quote')
        ->name('quotes.documents.store');
    Route::get('/quotes/{quote}/documents/{document}', [QuoteDocumentController::class, 'download'])
        ->whereNumber(['quote', 'document'])
        ->name('quotes.documents.download');
    Route::delete('/quotes/{quote}/documents/{document}', [QuoteDocumentController::class, 'destroy'])
        ->whereNumber(['quote', 'document'])
        ->name('quotes.documents.destroy');
    Route::get('/quotes/{quote}/print', [QuoteController::class, 'print'])
        ->whereNumber('quote')
        ->name('quotes.print');
    Route::get('/quotes/{quote}', [QuoteController::class, 'show'])
        ->whereNumber('quote')
        ->name('quotes.show');

    Route::get('/vehicles/export.xlsx', [VehicleController::class, 'index'])->defaults('excel', true)->name('vehicles.excel');
    Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
    Route::get('/vehicles/create', [VehicleController::class, 'create'])->name('vehicles.create');
    Route::get('/vehicles/supplier-matches', [VehicleController::class, 'supplierMatches'])
        ->name('vehicles.supplier-matches');
    Route::get('/vehicles/motorcheck-lookup', VehicleMotorcheckLookupController::class)
        ->name('vehicles.motorcheck-lookup');
    Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
    Route::get('/vehicles/{vehicle}/costs/create', [AppliedCostController::class, 'create'])
        ->whereNumber('vehicle')
        ->name('vehicles.costs.create');
    Route::post('/vehicles/{vehicle}/costs', [AppliedCostController::class, 'store'])
        ->whereNumber('vehicle')
        ->name('vehicles.costs.store');
    Route::get('/vehicles/{vehicle}/costs/{appliedCost}/edit', [AppliedCostController::class, 'edit'])
        ->whereNumber(['vehicle', 'appliedCost'])
        ->name('vehicles.costs.edit');
    Route::put('/vehicles/{vehicle}/costs/{appliedCost}', [AppliedCostController::class, 'update'])
        ->whereNumber(['vehicle', 'appliedCost'])
        ->name('vehicles.costs.update');
    Route::patch('/vehicles/{vehicle}/costs/{appliedCost}/reverse', [AppliedCostController::class, 'reverse'])
        ->whereNumber(['vehicle', 'appliedCost'])
        ->name('vehicles.costs.reverse');
    Route::post('/vehicles/{vehicle}/notes', [VehicleNoteController::class, 'store'])
        ->whereNumber('vehicle')
        ->name('vehicles.notes.store');
    Route::delete('/vehicles/{vehicle}/notes/{note}', [VehicleNoteController::class, 'destroy'])
        ->whereNumber(['vehicle', 'note'])
        ->name('vehicles.notes.destroy');
    Route::post('/vehicles/{vehicle}/documents', [VehicleDocumentController::class, 'store'])
        ->whereNumber('vehicle')
        ->name('vehicles.documents.store');
    Route::patch('/vehicles/{vehicle}/price-checker', VehiclePriceCheckerController::class)
        ->whereNumber('vehicle')
        ->name('vehicles.price-checker.update');
    Route::get('/vehicles/{vehicle}/documents/{document}', [VehicleDocumentController::class, 'download'])
        ->whereNumber(['vehicle', 'document'])
        ->name('vehicles.documents.download');
    Route::delete('/vehicles/{vehicle}/documents/{document}', [VehicleDocumentController::class, 'destroy'])
        ->whereNumber(['vehicle', 'document'])
        ->name('vehicles.documents.destroy');
    Route::get('/vehicles/{vehicle}/demo', [VehicleDemoController::class, 'create'])->whereNumber('vehicle')->name('vehicles.demo.create');
    Route::post('/vehicles/{vehicle}/demo', [VehicleDemoController::class, 'store'])->whereNumber('vehicle')->name('vehicles.demo.store');
    Route::get('/vehicles/{vehicle}/edit', [VehicleController::class, 'edit'])
        ->whereNumber('vehicle')
        ->name('vehicles.edit');
    Route::patch('/vehicles/{vehicle}/website', [VehicleWebsiteController::class, 'update'])->whereNumber('vehicle')->name('vehicles.website.update');
    Route::get('/vehicles/{vehicle}/windscreen/{orientation}', [VehicleWebsiteController::class, 'windscreen'])->whereNumber('vehicle')->whereIn('orientation', ['portrait', 'landscape'])->name('vehicles.windscreen');
    Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])
        ->whereNumber('vehicle')
        ->name('vehicles.update');
    Route::patch('/vehicles/{vehicle}/archive', [VehicleController::class, 'archive'])
        ->whereNumber('vehicle')
        ->name('vehicles.archive');
    Route::post('/vehicles/{vehicle}/supplier-credit-note', [VehicleController::class, 'supplierCreditNote'])
        ->whereNumber('vehicle')
        ->name('vehicles.supplier-credit-note');
    Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])
        ->whereNumber('vehicle')
        ->name('vehicles.show');

    Route::get('/parts/export.xlsx', [PartController::class, 'index'])->defaults('excel', true)->name('parts.excel');
    Route::get('/parts', [PartController::class, 'index'])->name('parts.index');
    Route::get('/parts/purchases', [PartPurchaseController::class, 'index'])
        ->name('part-purchases.index');
    Route::get('/parts/purchases/create', [PartPurchaseController::class, 'create'])
        ->name('part-purchases.create');
    Route::post('/parts/purchases/csv-preview', [PartPurchaseController::class, 'previewCsv'])
        ->name('part-purchases.csv-preview');
    Route::get('/parts/purchases/supplier-matches', [PartPurchaseController::class, 'supplierMatches'])
        ->name('part-purchases.supplier-matches');
    Route::get('/parts/purchases/part-matches', [PartPurchaseController::class, 'partMatches'])
        ->name('part-purchases.part-matches');
    Route::post('/parts/purchases', [PartPurchaseController::class, 'store'])
        ->name('part-purchases.store');
    Route::get('/parts/purchases/{partPurchase}/credit-note', [PartPurchaseController::class, 'createCreditNote'])
        ->whereNumber('partPurchase')
        ->name('part-purchases.credit-note');
    Route::get('/parts/purchases/{partPurchase}', [PartPurchaseController::class, 'show'])
        ->whereNumber('partPurchase')
        ->name('part-purchases.show');
    Route::get('/parts/sales', [PartSaleController::class, 'index'])
        ->name('part-sales.index');
    Route::get('/parts/sales/create', [PartSaleController::class, 'create'])
        ->name('part-sales.create');
    Route::get('/parts/sales/customer-matches', [PartSaleController::class, 'customerMatches'])
        ->name('part-sales.customer-matches');
    Route::get('/parts/sales/part-matches', [PartSaleController::class, 'partMatches'])
        ->name('part-sales.part-matches');
    Route::post('/parts/sales', [PartSaleController::class, 'store'])
        ->name('part-sales.store');
    Route::get('/parts/sales/{partSale}/credit-note', [PartSaleController::class, 'createCreditNote'])
        ->whereNumber('partSale')
        ->name('part-sales.credit-note');
    Route::post('/parts/sales/{partSale}/approve', [PartSaleController::class, 'approve'])->whereNumber('partSale')->name('part-sales.approve');
    Route::get('/parts/sales/{partSale}', [PartSaleController::class, 'show'])
        ->whereNumber('partSale')
        ->name('part-sales.show');
    Route::get('/parts/create', [PartController::class, 'create'])->name('parts.create');
    Route::post('/parts', [PartController::class, 'store'])->name('parts.store');
    Route::get('/parts/{part}/edit', [PartController::class, 'edit'])
        ->whereNumber('part')
        ->name('parts.edit');
    Route::put('/parts/{part}', [PartController::class, 'update'])
        ->whereNumber('part')
        ->name('parts.update');
    Route::post('/parts/{part}/inventory-adjustments', [PartController::class, 'adjustInventory'])
        ->whereNumber('part')
        ->name('parts.inventory.adjust');
    Route::patch('/parts/{part}/archive', [PartController::class, 'archive'])
        ->whereNumber('part')
        ->name('parts.archive');
    Route::patch('/parts/{part}/restore', [PartController::class, 'restore'])
        ->whereNumber('part')
        ->name('parts.restore');
    Route::get('/parts/{part}', [PartController::class, 'show'])
        ->whereNumber('part')
        ->name('parts.show');

    Route::get('/manage/costs', [CostController::class, 'index'])->name('costs.index');
    Route::get('/manage/costs/create', [CostController::class, 'create'])->name('costs.create');
    Route::post('/manage/costs', [CostController::class, 'store'])->name('costs.store');
    Route::get('/manage/costs/{cost}/edit', [CostController::class, 'edit'])
        ->whereNumber('cost')
        ->name('costs.edit');
    Route::put('/manage/costs/{cost}', [CostController::class, 'update'])
        ->whereNumber('cost')
        ->name('costs.update');
    Route::patch('/manage/costs/{cost}/archive', [CostController::class, 'archive'])
        ->whereNumber('cost')
        ->name('costs.archive');
    Route::patch('/manage/costs/{cost}/restore', [CostController::class, 'restore'])
        ->whereNumber('cost')
        ->name('costs.restore');

    Route::get('/manage/invoices/export.xlsx', [FinancialDocumentController::class, 'index'])->defaults('excel', true)->name('financial-documents.excel');
    Route::prefix('/manage/invoices/inbox')->name('incoming-invoices.')->group(function (): void {
        Route::get('/', [IncomingInvoiceController::class, 'index'])->name('index');
        Route::post('/', [IncomingInvoiceController::class, 'store'])->name('store');
        Route::get('/{invoice}', [IncomingInvoiceController::class, 'show'])->whereNumber('invoice')->name('show');
        Route::put('/{invoice}', [IncomingInvoiceController::class, 'update'])->whereNumber('invoice')->name('update');
        Route::get('/{invoice}/pdf', [IncomingInvoiceController::class, 'pdf'])->whereNumber('invoice')->name('pdf');
        Route::get('/{invoice}/vehicle-vat', [IncomingInvoiceController::class, 'vehicleVat'])->whereNumber('invoice')->name('vehicle-vat');
        Route::post('/{invoice}/xero-attachment', [IncomingInvoiceController::class, 'retryAttachment'])->whereNumber('invoice')->name('retry-attachment');
    });
    Route::get('/manage/invoices', [FinancialDocumentController::class, 'index'])
        ->name('financial-documents.index');
    Route::get('/manage/invoices/{financialDocument}', [FinancialDocumentController::class, 'show'])
        ->whereNumber('financialDocument')
        ->name('financial-documents.show');

    Route::get('/manage/overheads', [OverheadController::class, 'index'])->name('overheads.index');
    Route::get('/manage/overheads/create', [OverheadController::class, 'create'])->name('overheads.create');
    Route::get('/manage/overheads/supplier-matches', [OverheadController::class, 'supplierMatches'])
        ->name('overheads.supplier-matches');
    Route::get('/manage/overheads/vehicle-matches', [OverheadController::class, 'vehicleMatches'])->name('overheads.vehicle-matches');
    Route::post('/manage/overheads', [OverheadController::class, 'store'])->name('overheads.store');
    Route::get('/manage/overheads/{overhead}/credit-note', [OverheadController::class, 'createCreditNote'])
        ->whereNumber('overhead')
        ->name('overheads.credit-note');
    Route::get('/manage/overheads/{overhead}', [OverheadController::class, 'show'])
        ->whereNumber('overhead')
        ->name('overheads.show');
    Route::post('/manage/overheads/{overhead}/documents', [OverheadDocumentController::class, 'store'])
        ->whereNumber('overhead')
        ->name('overheads.documents.store');
    Route::get('/manage/overheads/{overhead}/documents/{document}', [OverheadDocumentController::class, 'download'])
        ->whereNumber('overhead')
        ->whereNumber('document')
        ->name('overheads.documents.download');
    Route::delete('/manage/overheads/{overhead}/documents/{document}', [OverheadDocumentController::class, 'destroy'])
        ->whereNumber('overhead')
        ->whereNumber('document')
        ->name('overheads.documents.destroy');

    Route::get('/manage/targets', [TargetController::class, 'index'])->name('targets.index');
    Route::put('/manage/targets', [TargetController::class, 'update'])->name('targets.update');

    Route::get('/manage/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/manage/users/create', [UserController::class, 'create'])->name('users.create');
    Route::patch('/manage/users/onboarding', [UserController::class, 'completeOnboarding'])->name('users.onboarding.complete');
    Route::post('/manage/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/manage/users/technicians', [UserController::class, 'technicians'])
        ->name('users.technicians');
    Route::patch('/manage/users/technicians/order', [UserController::class, 'reorderTechnicians'])
        ->name('users.technicians.order');
    Route::get('/manage/users/{user}/edit', [UserController::class, 'edit'])
        ->whereNumber('user')
        ->name('users.edit');
    Route::put('/manage/users/{user}', [UserController::class, 'update'])
        ->whereNumber('user')
        ->name('users.update');
    Route::get('/manage/users/{user}/hours', [TechnicianHoursController::class, 'show'])
        ->whereNumber('user')
        ->name('users.hours.show');
    Route::put('/manage/users/{user}/hours', [TechnicianHoursController::class, 'update'])
        ->whereNumber('user')
        ->name('users.hours.update');
    Route::patch('/manage/users/{user}/archive', [UserController::class, 'archive'])
        ->whereNumber('user')
        ->name('users.archive');
    Route::patch('/manage/users/{user}/restore', [UserController::class, 'restore'])
        ->whereNumber('user')
        ->name('users.restore');
    Route::patch('/manage/users/{user}/reset-password', [UserController::class, 'resetPassword'])
        ->whereNumber('user')
        ->name('users.reset-password');

    Route::get('/manage/vat-rates', [VatRateController::class, 'index'])->name('vat-rates.index');
    Route::get('/manage/vat-rates/create', [VatRateController::class, 'create'])->name('vat-rates.create');
    Route::post('/manage/vat-rates', [VatRateController::class, 'store'])->name('vat-rates.store');
    Route::get('/manage/vat-rates/{vatRate}/replacement', [VatRateController::class, 'replacement'])
        ->whereNumber('vatRate')
        ->name('vat-rates.replacement');
    Route::get('/manage/vat-rates/{vatRate}/edit', [VatRateController::class, 'edit'])
        ->whereNumber('vatRate')
        ->name('vat-rates.edit');
    Route::put('/manage/vat-rates/{vatRate}', [VatRateController::class, 'update'])
        ->whereNumber('vatRate')
        ->name('vat-rates.update');
    Route::patch('/manage/vat-rates/{vatRate}/archive', [VatRateController::class, 'archive'])
        ->whereNumber('vatRate')
        ->name('vat-rates.archive');
    Route::patch('/manage/vat-rates/{vatRate}/restore', [VatRateController::class, 'restore'])
        ->whereNumber('vatRate')
        ->name('vat-rates.restore');

    Route::get('/manage/payment-partners', [PaymentPartnerController::class, 'index'])
        ->name('payment-partners.index');
    Route::get('/manage/payment-partners/create', [PaymentPartnerController::class, 'create'])
        ->name('payment-partners.create');
    Route::post('/manage/payment-partners', [PaymentPartnerController::class, 'store'])
        ->name('payment-partners.store');
    Route::get('/manage/payment-partners/{paymentPartner}/edit', [PaymentPartnerController::class, 'edit'])
        ->whereNumber('paymentPartner')
        ->name('payment-partners.edit');
    Route::put('/manage/payment-partners/{paymentPartner}', [PaymentPartnerController::class, 'update'])
        ->whereNumber('paymentPartner')
        ->name('payment-partners.update');
    Route::patch('/manage/payment-partners/{paymentPartner}/archive', [PaymentPartnerController::class, 'archive'])
        ->whereNumber('paymentPartner')
        ->name('payment-partners.archive');
    Route::patch('/manage/payment-partners/{paymentPartner}/restore', [PaymentPartnerController::class, 'restore'])
        ->whereNumber('paymentPartner')
        ->name('payment-partners.restore');

    Route::get('/manage/job-card-pipelines', [JobCardPipelineController::class, 'index'])
        ->name('job-card-pipelines.index');
    Route::get('/manage/job-card-pipelines/create', [JobCardPipelineController::class, 'create'])
        ->name('job-card-pipelines.create');
    Route::post('/manage/job-card-pipelines', [JobCardPipelineController::class, 'store'])
        ->name('job-card-pipelines.store');
    Route::get('/manage/job-card-pipelines/{jobCardPipeline}/edit', [JobCardPipelineController::class, 'edit'])
        ->whereNumber('jobCardPipeline')
        ->name('job-card-pipelines.edit');
    Route::put('/manage/job-card-pipelines/{jobCardPipeline}', [JobCardPipelineController::class, 'update'])
        ->whereNumber('jobCardPipeline')
        ->name('job-card-pipelines.update');
    Route::patch('/manage/job-card-pipelines/{jobCardPipeline}/archive', [JobCardPipelineController::class, 'archive'])
        ->whereNumber('jobCardPipeline')
        ->name('job-card-pipelines.archive');
    Route::patch('/manage/job-card-pipelines/{jobCardPipeline}/restore', [JobCardPipelineController::class, 'restore'])
        ->whereNumber('jobCardPipeline')
        ->name('job-card-pipelines.restore');

    Route::get('/manage/keyboards', [KeyboardController::class, 'index'])->name('keyboards.index');
    Route::get('/manage/keyboards/create', [KeyboardController::class, 'create'])->name('keyboards.create');
    Route::post('/manage/keyboards', [KeyboardController::class, 'store'])->name('keyboards.store');
    Route::get('/manage/keyboards/{keyboard}/edit', [KeyboardController::class, 'edit'])->whereNumber('keyboard')->name('keyboards.edit');
    Route::put('/manage/keyboards/{keyboard}', [KeyboardController::class, 'update'])->whereNumber('keyboard')->name('keyboards.update');
    Route::patch('/manage/keyboards/{keyboard}/archive', [KeyboardController::class, 'archive'])->whereNumber('keyboard')->name('keyboards.archive');
    Route::patch('/manage/keyboards/{keyboard}/restore', [KeyboardController::class, 'restore'])->whereNumber('keyboard')->name('keyboards.restore');

    Route::get('/manage/stock-lists', [StockListController::class, 'index'])->name('stock-lists.index');
    Route::get('/manage/stock-lists/create', [StockListController::class, 'create'])->name('stock-lists.create');
    Route::post('/manage/stock-lists', [StockListController::class, 'store'])->name('stock-lists.store');
    Route::get('/manage/stock-lists/{stockList}/edit', [StockListController::class, 'edit'])->whereNumber('stockList')->name('stock-lists.edit');
    Route::put('/manage/stock-lists/{stockList}', [StockListController::class, 'update'])->whereNumber('stockList')->name('stock-lists.update');
    Route::patch('/manage/stock-lists/{stockList}/archive', [StockListController::class, 'archive'])->whereNumber('stockList')->name('stock-lists.archive');
    Route::patch('/manage/stock-lists/{stockList}/restore', [StockListController::class, 'restore'])->whereNumber('stockList')->name('stock-lists.restore');

    Route::put('/manage/vehicle-categories/type-settings', [VehicleCategoryController::class, 'updateTypeSettings'])->name('vehicle-categories.type-settings.update');
    Route::get('/manage/vehicle-categories', [VehicleCategoryController::class, 'index'])->name('vehicle-categories.index');
    Route::get('/manage/vehicle-categories/create', [VehicleCategoryController::class, 'create'])->name('vehicle-categories.create');
    Route::post('/manage/vehicle-categories', [VehicleCategoryController::class, 'store'])->name('vehicle-categories.store');
    Route::get('/manage/vehicle-categories/{vehicleCategory}/edit', [VehicleCategoryController::class, 'edit'])->whereNumber('vehicleCategory')->name('vehicle-categories.edit');
    Route::put('/manage/vehicle-categories/{vehicleCategory}', [VehicleCategoryController::class, 'update'])->whereNumber('vehicleCategory')->name('vehicle-categories.update');
    Route::patch('/manage/vehicle-categories/{vehicleCategory}/archive', [VehicleCategoryController::class, 'archive'])->whereNumber('vehicleCategory')->name('vehicle-categories.archive');
    Route::patch('/manage/vehicle-categories/{vehicleCategory}/restore', [VehicleCategoryController::class, 'restore'])->whereNumber('vehicleCategory')->name('vehicle-categories.restore');

    Route::get('/manage/custom-fields', [CustomFieldController::class, 'index'])->name('custom-fields.index');
    Route::get('/manage/custom-fields/create', [CustomFieldController::class, 'create'])->name('custom-fields.create');
    Route::post('/manage/custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
    Route::get('/manage/custom-fields/{customField}/edit', [CustomFieldController::class, 'edit'])->whereNumber('customField')->name('custom-fields.edit');
    Route::put('/manage/custom-fields/{customField}', [CustomFieldController::class, 'update'])->whereNumber('customField')->name('custom-fields.update');
    Route::patch('/manage/custom-fields/{customField}/archive', [CustomFieldController::class, 'archive'])->whereNumber('customField')->name('custom-fields.archive');
    Route::patch('/manage/custom-fields/{customField}/restore', [CustomFieldController::class, 'restore'])->whereNumber('customField')->name('custom-fields.restore');

    Route::get('/manage/email-templates', [EmailTemplateController::class, 'index'])->name('email-templates.index');
    Route::get('/manage/email-templates/create', [EmailTemplateController::class, 'create'])->name('email-templates.create');
    Route::post('/manage/email-templates', [EmailTemplateController::class, 'store'])->name('email-templates.store');
    Route::get('/manage/email-templates/{emailTemplate}/edit', [EmailTemplateController::class, 'edit'])->whereNumber('emailTemplate')->name('email-templates.edit');
    Route::put('/manage/email-templates/{emailTemplate}', [EmailTemplateController::class, 'update'])->whereNumber('emailTemplate')->name('email-templates.update');
    Route::patch('/manage/email-templates/{emailTemplate}/archive', [EmailTemplateController::class, 'archive'])->whereNumber('emailTemplate')->name('email-templates.archive');
    Route::patch('/manage/email-templates/{emailTemplate}/restore', [EmailTemplateController::class, 'restore'])->whereNumber('emailTemplate')->name('email-templates.restore');

    Route::get('/manage/dealer-info', [DealerInfoController::class, 'edit'])->name('dealer-info.edit');
    Route::get('/manage/dealer-info/icon', [DealerInfoAssetController::class, 'icon'])->name('dealer-info.icon');
    Route::post('/manage/dealer-info/icon', [DealerInfoAssetController::class, 'storeIcon'])->name('dealer-info.icon.store');
    Route::delete('/manage/dealer-info/icon', [DealerInfoAssetController::class, 'destroyIcon'])->name('dealer-info.icon.destroy');
    Route::put('/manage/dealer-info', [DealerInfoController::class, 'update'])->name('dealer-info.update');
    Route::get('/manage/dealer-info/logo', [DealerInfoAssetController::class, 'logo'])->name('dealer-info.logo');
    Route::post('/manage/dealer-info/logo', [DealerInfoAssetController::class, 'storeLogo'])->name('dealer-info.logo.store');
    Route::delete('/manage/dealer-info/logo', [DealerInfoAssetController::class, 'destroyLogo'])->name('dealer-info.logo.destroy');
    Route::get('/manage/dealer-info/invoice-details', [DealerInfoAssetController::class, 'invoiceDetails'])->name('dealer-info.invoice-details');
    Route::post('/manage/dealer-info/invoice-details', [DealerInfoAssetController::class, 'storeInvoiceDetails'])->name('dealer-info.invoice-details.store');
    Route::delete('/manage/dealer-info/invoice-details', [DealerInfoAssetController::class, 'destroyInvoiceDetails'])->name('dealer-info.invoice-details.destroy');
    Route::put('/manage/dealer-info/workshop/hours', [DealerWorkshopController::class, 'updateHours'])->name('dealer-info.workshop.hours.update');
    Route::put('/manage/dealer-info/workshop/breaks', [DealerWorkshopController::class, 'updateBreaks'])->name('dealer-info.workshop.breaks.update');
    Route::put('/manage/dealer-info/workshop/lifts', [DealerWorkshopController::class, 'updateLifts'])->name('dealer-info.workshop.lifts.update');
    Route::get('/manage/vehicle-catalogue', [DealerVehicleCatalogueController::class, 'index'])->name('vehicle-catalogue.index');
    Route::post('/manage/vehicle-catalogue/models', [DealerVehicleCatalogueController::class, 'saveModel'])->name('vehicle-catalogue.models.store');
    Route::put('/manage/vehicle-catalogue/models/{model}', [DealerVehicleCatalogueController::class, 'saveModel'])->whereNumber('model')->name('vehicle-catalogue.models.update');
    Route::put('/manage/vehicle-catalogue/types', [DealerVehicleCatalogueController::class, 'saveTypes'])->name('vehicle-catalogue.types.update');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/favourites', [ProfileController::class, 'addFavourite'])->name('profile.favourites.store');
    Route::get('/profile/change-password', [ProfileController::class, 'changePassword'])->name('profile.password.change');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::get('/manage/views', [SavedViewController::class, 'index'])->name('views.index');
    Route::post('/manage/views', [SavedViewController::class, 'store'])->name('views.store');
    Route::put('/manage/views/{savedView}', [SavedViewController::class, 'update'])
        ->whereNumber('savedView')
        ->name('views.update');
    Route::delete('/manage/views/{savedView}', [SavedViewController::class, 'destroy'])
        ->whereNumber('savedView')
        ->name('views.destroy');
    Route::put('/view-preference', [ViewPreferenceController::class, 'update'])->name('views.preference');

    Route::get('/manage/integrations/sms', [IntegrationController::class, 'sms'])->name('integrations.sms');
    Route::put('/manage/integrations/sms', [IntegrationController::class, 'updateSms'])->name('integrations.sms.update');
    Route::get('/manage/integrations/sms/balance', [IntegrationController::class, 'smsBalance'])->name('integrations.sms.balance');
    Route::get('/manage/integrations', [IntegrationController::class, 'index'])
        ->name('integrations.index');
    Route::put('/manage/integrations/motorcheck', [IntegrationController::class, 'updateMotorcheck'])
        ->name('integrations.motorcheck.update');
    Route::put('/manage/integrations/imap', [IntegrationController::class, 'updateImap'])
        ->name('integrations.imap.update');
    Route::post('/manage/integrations/imap/test', [IntegrationController::class, 'testImap'])
        ->name('integrations.imap.test');
    Route::get('/manage/xero', [XeroSyncController::class, 'index'])->name('xero.index');
    Route::get('/manage/xero/catalogue', [XeroSyncController::class, 'catalogue'])->name('xero.catalogue');
    Route::get('/manage/xero/contacts', [XeroSyncController::class, 'contacts'])->name('xero.contacts');
    Route::post('/contacts/{contact}/xero-link', [XeroSyncController::class, 'linkContact'])->whereNumber('contact')->name('contacts.xero-link');
    Route::post('/manage/xero/{type}/{id}/send', [XeroSyncController::class, 'send'])->whereIn('type', ['deposit', 'document'])->whereNumber('id')->name('xero.send');
    Route::post('/manage/xero/syncs/{sync}/inspect', [XeroSyncController::class, 'inspect'])->whereNumber('sync')->name('xero.inspect');
    Route::get('/manage/uploader', [UploaderController::class, 'index'])->name('uploader.index');
    Route::get('/manage/uploader/{vehicle}', [UploaderController::class, 'edit'])->whereNumber('vehicle')->name('uploader.edit');
    Route::patch('/manage/uploader/{vehicle}', [UploaderController::class, 'update'])->whereNumber('vehicle')->name('uploader.update');
    Route::post('/manage/uploader/{vehicle}/photos', [VehiclePhotoController::class, 'store'])->whereNumber('vehicle')->name('uploader.photos.store');
    Route::patch('/manage/uploader/{vehicle}/photos', [VehiclePhotoController::class, 'update'])->whereNumber('vehicle')->name('uploader.photos.update');
    Route::get('/manage/uploader/{vehicle}/photos/{filename}', [VehiclePhotoController::class, 'show'])->whereNumber('vehicle')->name('uploader.photos.show');

    Route::get('/manage/stock-check', [StockCheckController::class, 'index'])->name('stock-check.index');
    Route::post('/manage/stock-check/reconcile', [StockCheckController::class, 'reconcile'])->name('stock-check.reconcile');
    Route::post('/manage/stock-check/apply', [StockCheckController::class, 'apply'])->name('stock-check.apply');
    Route::get('/manage/stock-check/export', [StockCheckController::class, 'export'])->name('stock-check.export');
    Route::put('/manage/integrations/xero', [IntegrationController::class, 'updateXero'])
        ->name('integrations.xero.update');
    Route::get('/manage/integrations/xero/accounts', [IntegrationController::class, 'xeroAccountChoices'])->name('integrations.xero.accounts');
    Route::get('/manage/integrations/xero/connect', [IntegrationController::class, 'connectXero'])
        ->block(60, 5)->name('integrations.xero.connect');
    Route::get('/manage/integrations/xero/callback', [IntegrationController::class, 'xeroCallback'])
        ->block(60, 5)->name('integrations.xero.callback');
    Route::post('/manage/integrations/xero/organisation', [IntegrationController::class, 'selectXeroOrganisation'])
        ->block(60, 5)->name('integrations.xero.select-organisation');
    Route::delete('/manage/integrations/xero', [IntegrationController::class, 'disconnectXero'])
        ->block(90, 5)->name('integrations.xero.disconnect');
    require __DIR__.'/xero-additions.php';
    require __DIR__.'/docusign.php';
    require __DIR__.'/external-integrations.php';
});
