<?php

use App\Models\ReportExport;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reminders:process-due')->everyMinute()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [ReportExport::class]])->hourly()->withoutOverlapping();
Schedule::command('leads:import-emails')->everyMinute()->withoutOverlapping(5);
Schedule::command('invoices:import-supplier-pdfs')->everyFiveMinutes()->withoutOverlapping(15)->runInBackground()
    ->when(fn () => config('invoice-inbox.imap_user') || config('invoice-inbox.openai_key'));
Schedule::command('automations:process-due')->everyMinute()->withoutOverlapping(5);
Schedule::command('contacts:notify-inactive')->dailyAt('08:00')->timezone(config('h2o.display_timezone'))->withoutOverlapping();
Schedule::command('gowan:schedule')->dailyAt('01:15')->timezone(config('h2o.display_timezone'))->withoutOverlapping();
Schedule::command('vehicles:update-price-checker')
    ->dailyAt('00:10')
    ->timezone(config('h2o.display_timezone'))
    ->withoutOverlapping();
