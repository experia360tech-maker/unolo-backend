<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuditActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->route()->uri() !== 'api/v1/employees/import/validate' && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            try {
                $this->record($request, $response);
            } catch (Throwable) {
                // Do not turn an already committed operation into a retryable failure.
                Log::error('Audit insert failed.', ['route' => $request->route()->uri()]);
            }
        }

        return $response;
    }

    private function record(Request $request, Response $response): void
    {
        $route = $request->route()->uri();
        $success = $response->isSuccessful();
        $body = $success && $response instanceof JsonResponse ? $response->getData(true) : [];
        if ($route === 'api/v1/companies/register') {
            if (! $success) {
                return;
            }
            $company = $body['company']['id'];
            $actor = $body['admin']['id'];
            $event = 'registration';
        } else {
            $login = $route === 'api/v1/login';
            $user = $login ? $request->attributes->get('login_account') : $request->user();
            if (! $user?->company_id) {
                return;
            }
            $company = $user->company_id;
            $actor = $user->id;
            $event = match (true) {
                $login => $success ? 'login' : 'login_failed',
                $route === 'api/v1/logout' && $success => 'logout',
                default => $success ? 'write' : 'write_failed',
            };
        }

        // Only numeric identifiers from known response shapes and route parameters.
        $ids = match ($route) {
            'api/v1/employees/import' => $body['ids'] ?? [],
            'api/v1/tasks/bulk' => array_column($body['tasks'] ?? [], 'id'),
            'api/v1/beats' => array_column($body['data'] ?? [], 'id'),
            'api/v1/companies/register' => [$company],
            default => [$body['id'] ?? $body['attendance']['id'] ?? $body['location']['id'] ?? $body['payment_id'] ?? null],
        };
        $ids = array_values(array_filter($ids, 'is_int'));
        $target = array_values($request->route()->parameters())[0] ?? null;
        $record = filter_var($target, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $status = $body['status'] ?? $body['stage'] ?? null;
        $states = ['open', 'resolved', 'closed', 'pending', 'approved', 'rejected', 'cancelled', 'settled', 'completed', 'in_progress',
            'new', 'contacted', 'qualified', 'converted', 'lost', 'active', 'inactive'];

        DB::table('audit_logs')->insert([
            'company_id' => $company,
            'actor_id' => $actor,
            'event' => $event,
            'method' => $request->method(),
            'resource' => explode('/', $route)[2],
            'route' => $route,
            'record_id' => $record ?? (count($ids) === 1 ? $ids[0] : null),
            'result_ids' => json_encode($ids, JSON_THROW_ON_ERROR),
            'result_status' => in_array($status, $states, true) ? $status : null,
            'http_status' => $response->getStatusCode(),
            'created_at' => now('UTC'),
        ]);
    }
}
