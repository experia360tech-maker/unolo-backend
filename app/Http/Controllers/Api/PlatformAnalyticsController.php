<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformAnalyticsController
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['days' => 'sometimes|integer|in:7,30,90']);
        $days = (int) ($data['days'] ?? 30);
        $today = now('UTC')->startOfDay();
        $start = $today->copy()->subDays($days - 1);
        $end = $today->copy()->addDay();
        $daily = [];
        for ($day = $start->copy(); $day < $end; $day->addDay()) {
            $date = $day->toDateString();
            $daily[$date] = ['date' => $date, 'registrations' => 0, 'logins' => 0, 'failed' => 0];
        }

        $companies = DB::table('companies')->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('DATE(created_at) as day_key, COUNT(*) as total')->groupBy('day_key')->get();
        foreach ($companies as $row) {
            $daily[$row->day_key]['registrations'] = (int) $row->total;
        }

        $events = DB::table('audit_logs')->where('audit_logs.created_at', '>=', $start)
            ->where('audit_logs.created_at', '<', $end)->whereIn('event', ['login', 'login_failed']);
        $activity = (clone $events)->selectRaw('DATE(created_at) as day_key, event, COUNT(*) as total')
            ->groupBy('day_key', 'event')->get();
        foreach ($activity as $row) {
            $daily[$row->day_key][$row->event === 'login' ? 'logins' : 'failed'] = (int) $row->total;
        }

        $successful = $events->where('event', 'login');
        $active = (clone $successful)->distinct()->count('company_id');
        $top = $successful->join('companies', 'companies.id', '=', 'audit_logs.company_id')
            ->selectRaw('companies.id, companies.name, COUNT(*) as logins, COUNT(DISTINCT actor_id) as users')
            ->groupBy('companies.id', 'companies.name')->orderByDesc('logins')->orderBy('companies.id')->limit(5)->get();

        return response()->json([
            'from' => $start->toDateString(), 'to' => $today->toDateString(), 'timezone' => 'UTC',
            'totals' => [
                'registrations' => array_sum(array_column($daily, 'registrations')),
                'logins' => array_sum(array_column($daily, 'logins')),
                'failed' => array_sum(array_column($daily, 'failed')),
                'companies_with_logins' => $active,
            ],
            'daily' => array_values($daily), 'top_companies' => $top,
        ])->header('Cache-Control', 'no-store');
    }
}
