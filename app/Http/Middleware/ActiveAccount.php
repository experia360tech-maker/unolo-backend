<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class ActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user() instanceof User && $request->user()->hasCompanyAccess(), 403);

        return $next($request);
    }
}
