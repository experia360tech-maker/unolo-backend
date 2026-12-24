<?php

use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AttendanceCorrectionController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BeatController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\ClientPlanController;
use App\Http\Controllers\Api\CustomRoleController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\ExpensePolicyController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\HelpdeskController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\Api\LeavePolicyController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\LocationLookupController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PushDeviceController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RosterController;
use App\Http\Controllers\Api\TargetController;
use App\Http\Controllers\Api\TaskCompletionController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\VisitController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\SalesController;
use App\Http\Controllers\Api\PayrollController;
use App\Http\Controllers\Api\TravelController;
use App\Http\Middleware\ActiveAccount;
use App\Http\Middleware\AuditActivity;
use App\Http\Middleware\ModuleAccess;
use App\Http\Controllers\Api\PlatformAnalyticsController;
use App\Http\Controllers\Api\CompanyAdminController;
use App\Http\Controllers\Api\SuperAdminAuthController;
use App\Http\Controllers\Api\SuperAdminCompanyController;
use App\Http\Middleware\RequireSuperAdmin;
use App\Http\Middleware\PlatformAudit;
use App\Http\Controllers\Api\PlatformAuditController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(\App\Http\Middleware\MeasureApi::class)->group(function () {
    Route::prefix('super-admin')->controller(SuperAdminAuthController::class)->group(function () {
        Route::post('login', 'login')->middleware(['throttle:super-admin-login', PlatformAudit::class]);
        Route::middleware(['auth:sanctum', RequireSuperAdmin::class, PlatformAudit::class])->group(function () {
            Route::get('audit-logs', [PlatformAuditController::class, 'index']);
            Route::get('audit-logs/{source}/{id}', [PlatformAuditController::class, 'show'])->whereIn('source', ['company', 'platform', 'access'])->whereNumber('id');
            Route::prefix('support/tickets')->controller(SupportController::class)->group(function () {
                Route::get('/', 'index');
                Route::get('{ticket}', 'show')->whereNumber('ticket');
                Route::post('{ticket}/reply', 'change')->whereNumber('ticket');
                Route::post('{ticket}/resolve', 'change')->whereNumber('ticket');
                Route::post('{ticket}/reopen', 'change')->whereNumber('ticket');
            });
            Route::get('employee-overview', [SuperAdminCompanyController::class, 'employeeOverview']);
            Route::get('system-health', \App\Http\Controllers\Api\SystemHealthController::class);
            Route::get('analytics', [PlatformAnalyticsController::class, '__invoke']);
            Route::get('dashboard', [CompanyAdminController::class, 'dashboard']);
            Route::get('company-admins', [CompanyAdminController::class, 'index']);
            Route::post('companies/{company}/admins', [CompanyAdminController::class, 'save'])->whereNumber('company');
            Route::patch('companies/{company}/admins/{admin}', [CompanyAdminController::class, 'save'])->whereNumber(['company', 'admin']);
            Route::post('companies', [SuperAdminCompanyController::class, 'store']);
            Route::delete('companies/{id}', [SuperAdminCompanyController::class, 'destroy'])->whereNumber('id');
            Route::post('companies/{id}/restore', [SuperAdminCompanyController::class, 'restore'])->whereNumber('id');
            Route::get('companies', [SuperAdminCompanyController::class, 'index']);
            Route::get('companies/{id}', [SuperAdminCompanyController::class, 'show'])->whereNumber('id');
            Route::patch('companies/{id}/status', [SuperAdminCompanyController::class, 'status'])->whereNumber('id');
            Route::patch('password', 'changePassword')->middleware('throttle:platform-password');
            Route::get('me', 'me');
            Route::post('logout', 'logout');
        });
    });

    Route::get('health', HealthController::class);
    Route::post('companies/register', [OrganizationController::class, 'register'])
        ->middleware(['throttle:company-registration', AuditActivity::class]);
    Route::post('/login', [AuthController::class, 'login'])->middleware(AuditActivity::class);
    Route::middleware(['auth:sanctum', AuditActivity::class, ActiveAccount::class, ModuleAccess::class])->group(function () {
        Route::middleware('can:manage-directory')->controller(AuditLogController::class)->group(function () {
            Route::get('audit-logs', 'index');
            Route::get('audit-logs/{id}', 'show')->whereNumber('id');
        });
        Route::prefix('support/tickets')->controller(SupportController::class)->middleware('can:manage-directory')->group(function () {
            Route::get('/', 'index');
            Route::get('{ticket}', 'show')->whereNumber('ticket');
            Route::post('/', 'store');
            Route::post('{ticket}/reply', 'change')->whereNumber('ticket');
            Route::post('{ticket}/reopen', 'change')->whereNumber('ticket');
        });
        Route::get('helpdesk/unread-count', [HelpdeskController::class, 'unreadCount']);
        Route::prefix('helpdesk/tickets')->controller(HelpdeskController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show')->whereNumber('id');
            Route::patch('{id}', 'assign')->whereNumber('id')->middleware('can:manage-directory');
            Route::post('{id}/read', 'markRead')->whereNumber('id');
            Route::post('{id}/comments', 'comment')->whereNumber('id');
            Route::patch('{id}/status', 'transition')->whereNumber('id');
        });
        Route::prefix('travel')->controller(TravelController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show')->whereNumber('id');
            Route::patch('{id}/review', 'review')->whereNumber('id');
            Route::post('{id}/cancel', 'cancel')->whereNumber('id');
            Route::middleware('can:manage-directory')->group(function () {
                Route::post('{id}/advance', 'advance')->whereNumber('id');
                Route::post('{id}/settle', 'settle')->whereNumber('id');
            });
        });
        Route::get('me/permissions', [CustomRoleController::class, 'mine']);
        Route::middleware('can:manage-directory')->controller(CustomRoleController::class)->group(function () {
            Route::get('roles', 'index');
            Route::post('roles', 'save');
            Route::put('roles/{id}', 'save')->whereNumber('id');
            Route::delete('roles/{id}', 'destroy')->whereNumber('id');
            Route::put('employees/{user}/custom-role', 'assign')->whereNumber('user');
        });
        Route::prefix('leads')->controller(LeadController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('pipeline', 'pipeline');
            Route::post('/', 'store');
            Route::get('{id}', 'show')->whereNumber('id');
            Route::patch('{id}', 'update')->whereNumber('id');
            Route::post('{id}/follow-ups', 'followUp')->whereNumber('id');
            Route::post('{id}/convert', 'convert')->whereNumber('id');
        });
        Route::prefix('inventory')->controller(InventoryController::class)->middleware('can:view-inventory')->group(function () {
            Route::get('warehouses', 'warehouses');
            Route::get('stock', 'stock');
            Route::get('movements', 'history');
            Route::middleware('can:manage-directory')->group(function () {
                Route::post('warehouses', 'createWarehouse');
                Route::put('threshold', 'threshold');
                Route::post('movements', 'move');
            });
        });
        Route::prefix('payslips')->controller(PayrollController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('{id}', 'show')->whereNumber('id');
            Route::middleware('can:manage-directory')->group(function () {
                Route::put('/', 'save');
                Route::post('{id}/publish', 'publish')->whereNumber('id');
            });
        });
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
            Route::post('employees/import/validate', [$employees, 'validateImport']);
            Route::post('employees/import', [$employees, 'import']);
            Route::post('employees', [$employees, 'save']);
            Route::patch('employees/{employee}', [$employees, 'save'])->whereNumber('employee');
        });
        Route::patch('change-password', [AuthController::class, 'changePassword'])->middleware('throttle:company-password');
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
        Route::get('locations/{operation}', LocationLookupController::class)
            ->whereIn('operation', ['search', 'autocomplete', 'reverse'])
            ->middleware('throttle:30,1,location-lookup');
        Route::get('locations/settings', [LocationController::class, 'settings']);
        Route::get('locations/live', [LocationController::class, 'live']);
        Route::get('locations/site-stays', [LocationController::class, 'stays']);
        Route::get('locations/history', [LocationController::class, 'history']);
        Route::middleware('can:manage-directory')->group(function () {
            Route::patch('locations/settings', [LocationController::class, 'settings']);
            Route::get('locations/geofences', [LocationController::class, 'fences']);
            Route::post('locations/geofences', [LocationController::class, 'createFence']);
            Route::patch('locations/geofences/{id}', [LocationController::class, 'updateFence'])->whereNumber('id');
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
        Route::get('targets', [TargetController::class, 'index']);
        Route::patch('targets', [TargetController::class, 'save']);
        Route::get('product-categories', [CatalogController::class, 'categories']);
        Route::get('products', [CatalogController::class, 'products']);
        Route::middleware('can:manage-directory')->group(function () {
            Route::post('product-categories', [CatalogController::class, 'category']);
            Route::patch('product-categories/{id}', [CatalogController::class, 'category'])->whereNumber('id');
            Route::post('products', [CatalogController::class, 'product']);
            Route::patch('products/{id}', [CatalogController::class, 'product'])->whereNumber('id');
        });
        Route::get('orders', [SalesController::class, 'index']);
        Route::post('orders', [SalesController::class, 'store']);
        Route::get('orders/{id}', [SalesController::class, 'show'])->whereNumber('id');
        Route::post('orders/{id}/payments', [SalesController::class, 'payment'])->whereNumber('id');
        Route::get('reports/sales', [SalesController::class, 'report']);
        Route::get('beats', [BeatController::class, 'index']);
        Route::post('beats', [BeatController::class, 'store']);
        Route::get('beats/{id}', [BeatController::class, 'show'])->whereNumber('id');
        Route::post('beats/{id}/cancel', [BeatController::class, 'cancel'])->whereNumber('id');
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
