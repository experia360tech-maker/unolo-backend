<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class MeasureApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);
        $response = $next($request);
        $elapsed = intdiv(hrtime(true) - $start, 1000);

        try {
            $minute = intdiv(now()->timestamp, 60);
            $bucket = DB::table('api_minutes')->where('minute', $minute);
            $metrics = [
                'requests' => 1,
                'errors' => (int) $response->isServerError(),
                'duration_us' => $elapsed,
            ];
            if (! $bucket->incrementEach($metrics)) {
                if (DB::table('api_minutes')->insertOrIgnore(['minute' => $minute] + $metrics)) {
                    DB::table('api_minutes')->where('minute', '<', $minute - 14)->delete();
                } else {
                    // Another worker created this minute first.
                    $bucket->incrementEach($metrics);
                }
            }
        } catch (Throwable) {
            // Losing telemetry must never replace the original API response.
        }

        return $response;
    }
}
