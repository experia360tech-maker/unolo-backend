<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlatformAudit
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->isMethodSafe()) {
            return $response;
        }
        try {
            $route = $request->route()->uri();
            $ok = $response->isSuccessful();
            $login = $route === 'api/v1/super-admin/login';
            $registration = $route === 'api/v1/super-admin/companies';
            $access = str_ends_with($route, '/status') || $request->isMethod('DELETE') || str_ends_with($route, '/restore');
            // Successful company transitions already have a transactional history entry.
            if ($access && $ok) {
                return $response;
            }
            $support = $request->route('ticket') !== null;
            $event = match (true) {
                $support => 'support_'.basename($route),
                $login => $ok ? 'login' : 'login_failed',
                str_ends_with($route, '/logout') => 'logout',
                $registration => 'company_create',
                $access => 'access_change',
                str_ends_with($route, '/password') => 'password_change',
                $request->route('admin') && $request->has('password') => 'admin_password_reset',
                $request->isMethod('POST') => 'admin_create',
                default => 'admin_update',
            };
            $company = $support ? $request->attributes->get('support_company') : ($request->route('company') ?? $request->route('id'));
            $record = $request->route('ticket') ?? $request->route('admin');
            if ($registration && $ok) {
                $company = $record = $response->getData(true)['company']['id'];
            }
            if ($event === 'admin_create' && $ok) {
                $record = $response->getData(true)['id'];
            }
            DB::table('platform_audit_logs')->insert([
                'actor_id' => $login ? $request->attributes->get('platform_actor') : $request->user()->id,
                'company_id' => $company, 'record_id' => $record, 'event' => $event,
                'method' => $request->method(), 'route' => $route,
                'http_status' => $response->getStatusCode(), 'created_at' => now('UTC'),
            ]);
        } catch (Throwable) {
            Log::error('Platform audit insert failed.', ['route' => $request->route()->uri()]);
        }

        return $response;
    }
}
