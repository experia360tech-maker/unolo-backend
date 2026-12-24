<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\EmployeeController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Route;

Route::get('/', [HealthController::class, 'home']);
Route::get('/login', [HealthController::class, 'home']);

Route::middleware('guest')->group(function () {
    Route::get('/login/form', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')->name('logout');

// Temporary session diagnostic — outside auth middleware
Route::get('/session-check', function () {
    $manager = app('session');

    return response()->json([
        'config_driver' => config('session.driver'),
        'manager_config' => $manager->getSessionConfig(),
        'session_started' => $manager->driver()->isStarted(),
    ]);
});

Route::middleware(['auth', ActiveAccount::class])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::resource('employees', EmployeeController::class)->except('show')->middleware('can:manage-directory');
});

Route::view('/super-admin', 'super-admin')->name('super-admin');
