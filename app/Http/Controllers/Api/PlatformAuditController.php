<?php

namespace App\Http\Controllers\Api;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PlatformAuditController
{
    private function events(): Builder
    {
        $company = DB::table('audit_logs as a')
            ->leftJoin('users as u', fn ($join) => $join->on('u.id', 'a.actor_id')->on('u.company_id', 'a.company_id'))
            ->selectRaw("'company' as source, a.id, a.company_id, a.actor_id, u.name as actor, a.event, a.method, a.route, a.record_id, a.http_status, a.created_at, a.resource");
        $platform = DB::table('platform_audit_logs as a')
            ->leftJoin('super_admins as u', 'u.id', '=', 'a.actor_id')
            ->selectRaw("'platform', a.id, a.company_id, a.actor_id, u.name, a.event, a.method, a.route, a.record_id, a.http_status, a.created_at,
                CASE WHEN a.event IN ('support_reply', 'support_resolve', 'support_reopen') THEN 'support' WHEN a.event = 'company_create' THEN 'companies' WHEN a.company_id IS NULL THEN 'session' WHEN a.event = 'access_change' THEN 'companies' ELSE 'company-admins' END");
        $access = DB::table('company_access_changes as a')
            ->leftJoin('super_admins as u', 'u.id', '=', 'a.super_admin_id')
            ->selectRaw("'access', a.id, a.company_id, a.super_admin_id, u.name,
                CASE WHEN a.status = 'active' THEN 'reactivate' WHEN a.status = 'deleted' THEN 'company_delete' WHEN a.status = 'restored' THEN 'company_restore' ELSE 'suspend' END,
                CASE a.status WHEN 'deleted' THEN 'DELETE' WHEN 'restored' THEN 'POST' ELSE 'PATCH' END,
                CASE a.status WHEN 'deleted' THEN 'api/v1/super-admin/companies/{id}' WHEN 'restored' THEN 'api/v1/super-admin/companies/{id}/restore' ELSE 'api/v1/super-admin/companies/{id}/status' END, a.company_id, 200, a.created_at, 'companies'");

        return DB::query()->fromSub($company->unionAll($platform)->unionAll($access), 'events')
            ->leftJoin('companies as c', 'c.id', '=', 'events.company_id')
            ->select('events.*', 'c.name as company');
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'source' => 'sometimes|in:company,platform,access',
            'company_id' => 'sometimes|integer|min:1',
            'actor_id' => 'sometimes|integer|min:1',
            'event' => 'sometimes|in:login,login_failed,logout,registration,write,write_failed,admin_create,admin_update,password_change,admin_password_reset,company_create,company_delete,company_restore,access_change,suspend,reactivate,support_reply,support_resolve,support_reopen',
            'outcome' => 'sometimes|in:success,failure',
            'search' => 'sometimes|string|max:120',
            'from' => 'sometimes|date_format:Y-m-d',
            'to' => 'sometimes|date_format:Y-m-d',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ]);
        $query = $this->events();
        foreach (['source', 'company_id', 'actor_id', 'event'] as $key) {
            if (isset($filters[$key])) {
                $query->where('events.'.$key, $filters[$key]);
            }
        }
        if (isset($filters['from'])) {
            $query->where('events.created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            if (isset($filters['from'])) {
                $request->validate(['to' => 'after_or_equal:from']);
            }
            $query->where('events.created_at', '<', Carbon::parse($filters['to'], 'UTC')->addDay());
        }
        if (isset($filters['outcome'])) {
            $query->whereBetween('http_status', [200, 299], 'and', $filters['outcome'] === 'failure');
        }
        if (isset($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->whereLike('actor', $term)->orWhereLike('c.name', $term)->orWhereLike('resource', $term));
        }
        $page = $query->orderByDesc('events.created_at')->orderBy('source')->orderByDesc('events.id')->paginate(25);

        return response()->json($page)->header('Cache-Control', 'no-store');
    }

    public function show(string $source, int $id)
    {
        $event = $this->events()->where('source', $source)->where('events.id', $id)->first();
        abort_unless($event, 404);
        if ($source === 'access') {
            $event->reason = DB::table('company_access_changes')->where('id', $id)->value('reason');
        }
        if ($source === 'company') {
            $entry = DB::table('audit_logs')->find($id);
            $event->result_ids = json_decode($entry->result_ids);
            $event->result_status = $entry->result_status;
        }

        return response()->json($event)->header('Cache-Control', 'no-store');
    }
}
