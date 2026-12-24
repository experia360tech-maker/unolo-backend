<?php

namespace App\Http\Controllers\Api;

use Illuminate\Support\Facades\DB;
use Throwable;

class SystemHealthController
{
    public function __invoke()
    {
        $headers = ['Cache-Control' => 'no-store'];
        $start = hrtime(true);
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            return response()->json(['status' => 'unavailable', 'database' => ['connected' => false],
                'api' => null, 'failed_jobs' => null], 503, $headers);
        }
        $latency = round((hrtime(true) - $start) / 1e6, 2);
        $minute = intdiv(now()->timestamp, 60);
        try {
            $stats = DB::table('api_minutes')->whereBetween('minute', [$minute - 14, $minute])
                ->selectRaw('SUM(requests) as hits, SUM(errors) as failures, SUM(duration_us) as elapsed')->first();
            $hits = (int) $stats->hits;
            $api = ['window_minutes' => 15, 'requests' => $hits, 'server_errors' => (int) $stats->failures,
                'average_ms' => $hits ? round($stats->elapsed / $hits / 1000, 2) : null];
        } catch (Throwable) {
            $api = null;
        }

        $failed = null;
        if (in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            try {
                $jobs = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'));
                $failed = ['total' => $jobs->count(), 'last_24h' => $jobs->where('failed_at', '>=', now()->subDay())->count()];
            } catch (Throwable) {
                // Unavailable failure storage is distinct from an empty queue history.
            }
        }

        return response()->json([
            'status' => $api === null || $api['server_errors'] || $failed === null || $failed['total'] ? 'degraded' : 'ok',
            'database' => ['connected' => true, 'latency_ms' => $latency],
            'api' => $api,
            'failed_jobs' => $failed,
        ], 200, $headers);
    }
}
