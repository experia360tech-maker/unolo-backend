<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\VisitController;

Route::prefix('v1')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn']);
        Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut']);
        Route::get('/attendance', [AttendanceController::class, 'index']);
        Route::post('/locations', [LocationController::class, 'store']);
        Route::get('/locations/latest', [LocationController::class, 'latest']);
        Route::apiResource('/tasks', TaskController::class)->only(['index','show','update']);
        Route::apiResource('/clients', ClientController::class)->only(['index','show','store','update']);
        Route::apiResource('/visits', VisitController::class)->only(['index','store','show']);
        Route::apiResource('/expenses', ExpenseController::class)->only(['index','store','show']);
        Route::apiResource('/leaves', LeaveController::class)->only(['index','store','show']);
    });
});
