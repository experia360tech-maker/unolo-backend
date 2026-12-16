<?php

use App\Services\DailyReport;
use App\Services\PushDelivery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('about:project', function () {
    $this->info('Unolo Clone field force management application');
});

Artisan::command('reports:daily', function (DailyReport $report) {
    $report->generate();
})->purpose('Build yesterday�s private performance CSV for enabled companies');

Schedule::command('reports:daily')->dailyAt('06:00')->timezone('Asia/Kolkata');

Artisan::command('push:send', function (PushDelivery $worker) {
    if (! config('push.credentials')) {
        $this->warn('Push disabled. Set FCM_CREDENTIALS_PATH to enable delivery.');
    }
    try {
        $failed = $worker->run();
    } catch (Throwable) {
        $this->error('Push delivery unavailable. Check migrations, Firebase credentials and network connectivity.');

        return 1;
    }
    if ($failed) {
        $this->error("Push delivery failed for $failed messages.");

        return 1;
    }

    return 0;
})->purpose('Deliver pending device alerts through Firebase Cloud Messaging');

Schedule::command('push:send')->everyMinute()->runInBackground()->when(fn () => (bool) config('push.credentials') || now()->minute === 0);
