<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AttendanceCorrectionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\ClientPlanController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\ExpensePolicyController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\Api\LeavePolicyController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PushDeviceController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RosterController;
use App\Http\Controllers\Api\TaskCompletionController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\VisitController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::middleware(['auth:sanctum', ActiveAccount::class])->group(function () {
        Route::put('push/device', [PushDeviceController::class, 'register']);
        Route::delete('push/device', [PushDeviceController::class, 'remove']);
        Route::get('reports/daily', [ReportController::class, 'latest'])->middleware('can:manage-directory');
        Route::get('dashboard', [ReportController::class, 'dashboard']);
        Route::get('reports/performance', [ReportController::class, 'performance']);
        Route::get('reports/export', [ReportController::class, 'export']);
        $employees = EmployeeController::class;
        $org = OrganizationController::class;
        Route::get('company', [$org, 'company']);
        Route::get('employees', [$employees, 'index']);
        Route::get('employees/{employee}', [$employees, 'show'])->whereNumber('employee');
        Route::middleware('can:manage-directory')->group(function () use ($employees, $org) {
            Route::patch('company', [$org, 'company']);
            Route::get('teams', [$org, 'teams']);
            Route::post('teams', [$org, 'saveTeam']);
            Route::patch('teams/{team}', [$org, 'saveTeam'])->whereNumber('team');
            Route::delete('teams/{team}', [$org, 'deleteTeam'])->whereNumber('team');
            Route::post('employees/import', [$employees, 'import']);
            Route::post('employees', [$employees, 'save']);
            Route::patch('employees/{employee}', [$employees, 'save'])->whereNumber('employee');
        });
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::prefix('attendance')->group(function () {
            Route::get('report', [RosterController::class, 'report']);
            Route::get('shifts', [RosterController::class, 'index']);
            Route::post('shifts', [RosterController::class, 'store'])->middleware('can:manage-directory');
            Route::delete('shifts/{id}', [RosterController::class, 'destroy'])->whereNumber('id')->middleware('can:manage-directory');
            Route::get('{id}/photos/{side}', [AttendanceController::class, 'photo'])->whereNumber('id')->whereIn('side', ['check_in', 'check_out']);
            Route::get('corrections', [AttendanceCorrectionController::class, 'index']);
            Route::post('{id}/corrections', [AttendanceCorrectionController::class, 'store'])->whereNumber('id');
            Route::patch('corrections/{id}', [AttendanceCorrectionController::class, 'review'])->whereNumber('id');
        });
        Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn']);
        Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut']);
        Route::get('/attendance', [AttendanceController::class, 'index']);
        Route::post('/locations', [LocationController::class, 'store']);
        Route::get('locations/settings', [LocationController::class, 'settings']);
        Route::get('locations/live', [LocationController::class, 'live']);
        Route::get('locations/history', [LocationController::class, 'history']);
        Route::middleware('can:manage-directory')->group(function () {
            Route::patch('locations/settings', [LocationController::class, 'settings']);
            Route::get('locations/geofences', [LocationController::class, 'fences']);
            Route::post('locations/geofences', [LocationController::class, 'createFence']);
            Route::delete('locations/geofences/{id}', [LocationController::class, 'deleteFence'])->whereNumber('id');
        });
        Route::get('/locations/latest', [LocationController::class, 'latest']);
        Route::prefix('tasks')->group(function () {
            Route::post('bulk', [TaskController::class, 'bulk']);
            Route::get('alerts', [TaskController::class, 'alerts']);
            Route::get('report', [TaskController::class, 'report']);
            Route::post('{id}/otp', [TaskCompletionController::class, 'issue'])->whereNumber('id');
            Route::post('{id}/complete', [TaskCompletionController::class, 'complete'])->whereNumber('id');
            Route::get('{id}/proof', [TaskCompletionController::class, 'proof'])->whereNumber('id');
        });
        Route::apiResource('/tasks', TaskController::class)->only(['index', 'store', 'show', 'update'])->whereNumber('task');
        Route::get('clients/map', [ClientController::class, 'map']);
        Route::get('clients/{id}/activity', [ClientController::class, 'activity'])->whereNumber('id');
        Route::post('clients/{id}/plans', [ClientPlanController::class, 'store'])->whereNumber('id');
        Route::get('client-plans', [ClientPlanController::class, 'index']);
        Route::patch('client-plans/{id}', [ClientPlanController::class, 'update'])->whereNumber('id');
        Route::post('visits/{id}/check-out', [VisitController::class, 'checkout'])->whereNumber('id');
        Route::get('visits/{id}/photo', [VisitController::class, 'photo'])->whereNumber('id');
        Route::apiResource('/clients', ClientController::class)->only(['index', 'show', 'store', 'update'])->whereNumber('client');
        Route::apiResource('/visits', VisitController::class)->only(['index', 'store', 'show'])->whereNumber('visit');
        Route::prefix('expenses')->group(function () {
            Route::get('policies', [ExpensePolicyController::class, 'index']);
            Route::post('policies', [ExpensePolicyController::class, 'save'])->middleware('can:manage-directory');
            Route::patch('policies/{id}', [ExpensePolicyController::class, 'save'])->whereNumber('id')->middleware('can:manage-directory');
            Route::get('report', [ExpenseController::class, 'report']);
            Route::get('{id}/receipt', [ExpenseController::class, 'receipt'])->whereNumber('id');
            Route::patch('{id}/review', [ExpenseController::class, 'review'])->whereNumber('id');
        });
        Route::apiResource('/expenses', ExpenseController::class)->only(['index', 'store', 'show'])->whereNumber('expense');
        Route::prefix('leaves')->group(function () {
            Route::get('policies', [LeavePolicyController::class, 'index']);
            Route::post('policies', [LeavePolicyController::class, 'save'])->middleware('can:manage-directory');
            Route::patch('policies/{id}', [LeavePolicyController::class, 'save'])->whereNumber('id')->middleware('can:manage-directory');
            Route::get('balances', [LeavePolicyController::class, 'balances']);
            Route::get('calendar', [LeaveController::class, 'calendar']);
            Route::patch('{id}/review', [LeaveController::class, 'review'])->whereNumber('id');
            Route::post('{id}/cancel', [LeaveController::class, 'cancel'])->whereNumber('id');
        });
        Route::apiResource('/leaves', LeaveController::class)->only(['index', 'store', 'show'])->whereNumber('leave');
    });
});
