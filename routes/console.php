<?php

use App\Models\SuperAdmin;
use App\Services\DailyReport;
use App\Services\PushDelivery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

Artisan::command('super-admin:create {email} {name}', function () {
    $identity = [
        'email' => Str::lower(trim($this->argument('email'))),
        'name' => trim($this->argument('name')),
    ];
    $validator = validator($identity, [
        'email' => ['required', 'email', 'max:255', 'unique:super_admins,email'],
        'name' => ['required', 'string', 'max:100'],
    ]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }

    $password = $this->secret('Password (12 to 72 bytes)');
    if (! is_string($password) || strlen(trim($password)) < 12 || strlen($password) > 72
        || $password !== $this->secret('Confirm password')) {
        $this->error('Invalid or mismatched password.');

        return 1;
    }

    SuperAdmin::create($identity + ['password' => Hash::make($password)]);
    $this->info('Super admin created.');
})->purpose('Create a platform account without company membership');

Artisan::command('super-admin:reset-password {email}', function () {
    $admin = SuperAdmin::where('email', Str::lower(trim($this->argument('email'))))->first();
    if (! $admin) {
        $this->error('Super Admin not found.');

        return 1;
    }
    $password = $this->secret('New password');
    if (! is_string($password) || $password !== $this->secret('Confirm password')) {
        $this->error('Passwords must match.');

        return 1;
    }
    try {
        $admin->replacePassword($password);
    } catch (ValidationException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    Log::info('Super Admin password reset via console', ['super_admin_id' => $admin->id]);
    $this->info('Password updated. All Super Admin sessions for this account have been revoked.');
})->purpose('Recover a Super Admin account from a trusted server shell');
