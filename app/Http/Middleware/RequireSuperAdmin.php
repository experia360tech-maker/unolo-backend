<?php

namespace App\Http\Middleware;

use App\Models\SuperAdmin;
use Closure;
use Illuminate\Http\Request;

class RequireSuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $admin = $request->user();
        abort_unless($admin instanceof SuperAdmin && $admin->is_active
            && $admin->tokenCan('platform'), 403);

        return $next($request);
    }
}
