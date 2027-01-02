<?php

use App\Services\RecurringInvoiceIssueService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('invoices:issue-recurring', function (RecurringInvoiceIssueService $service) {
    $this->info("Issued {$service->issueDue()} recurring invoice(s).");
})->purpose('Create and email the recurring invoices that are due');

// Hourly in working hours, so a schedule set up for today goes out within the hour
Schedule::command('invoices:issue-recurring')
    ->hourly()
    ->between('7:00', '20:00')
    ->withoutOverlapping();
