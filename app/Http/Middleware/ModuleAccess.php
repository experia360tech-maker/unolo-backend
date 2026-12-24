<?php

namespace App\Http\Middleware;

use App\Models\CustomRole;
use Closure;
use Illuminate\Http\Request;

class ModuleAccess
{
    public function handle(Request $request, Closure $next)
    {
        $role = CustomRole::forUser($request->user());
        $path = $request->route()->uri();
        if (! $role || in_array($path, ['api/v1/me', 'api/v1/logout', 'api/v1/change-password', 'api/v1/me/permissions'], true)) {
            return $next($request);
        }

        // Use the matched route template so URL encoding cannot change the module.
        $resource = explode('/', $path)[2];
        $module = match ($resource) {
            'employees', 'teams', 'company' => 'directory',
            'clients', 'client-plans', 'visits' => 'crm',
            'product-categories', 'products', 'orders' => 'sales',
            'dashboard', 'reports' => 'reports',
            'payslips' => 'payroll',
            default => $resource,
        };
        // Acknowledging a visible ticket only changes the reader's own state.
        $write = $path !== 'api/v1/helpdesk/tickets/{id}/read' && ! in_array($request->method(), ['GET', 'HEAD'], true);
        abort_unless($role->allows($module, $write), 403);
        if ($path === 'api/v1/leads/{id}/convert') {
            abort_unless($role->allows('crm', true), 403);
        }
        if ($path === 'api/v1/reports/sales') {
            abort_unless($role->allows('sales'), 403);
        }

        return $next($request);
    }
}
