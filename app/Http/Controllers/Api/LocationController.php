<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\LocationPing;
use App\Services\PushAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocationController extends Controller
{
    private const COORDINATES = ['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180'];

    private function company(Request $r)
    {
        return DB::table('companies')->where('id', $r->user()->company_id);
    }

    private function zones(Request $r)
    {
        return DB::table('geofences')->where('company_id', $r->user()->company_id);
    }

    public function settings(Request $r)
    {
        $company = $this->company($r);
        if ($r->isMethod('patch')) {
            $company->update($r->validate(['location_interval_seconds' => 'required|integer|between:15,3600']) + ['updated_at' => now()]);
        }

        return response()->json(['location_interval_seconds' => $company->value('location_interval_seconds'),
            'checked_in' => Attendance::where('user_id', $r->user()->id)->whereNull('check_out_at')->exists()]);
    }

    public function fences(Request $r)
    {
        return $this->zones($r)->orderBy('id')->paginate(50);
    }

    public function createFence(Request $r)
    {
        $data = $r->validate(self::COORDINATES + ['name' => 'required|string|max:100', 'radius_m' => 'required|integer|between:10,50000']);
        $id = $this->zones($r)->insertGetId($data + ['company_id' => $r->user()->company_id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json($this->zones($r)->find($id), 201);
    }

    public function deleteFence(Request $r, int $id)
    {
        abort_unless($this->zones($r)->where('id', $id)->delete(), 404);

        return response()->noContent();
    }

    public function store(Request $r)
    {
        $data = $r->validate(self::COORDINATES + ['accuracy_m' => 'nullable|numeric|between:0,999999.99', 'recorded_at' => 'nullable|date|before_or_equal:now']);
        $time = Carbon::parse($data['recorded_at'] ?? now())->setTimezone(config('app.timezone'))->startOfSecond();

        return DB::transaction(function () use ($r, $data, $time) {
            $id = $r->user()->id;
            $shift = Attendance::where('user_id', $id)->whereNull('check_out_at')->latest('check_in_at')->lockForUpdate()->first();
            if (! $shift) {
                return response()->json(['message' => 'Check in before sharing location.'], 409);
            }
            if ($time->lt($shift->check_in_at)) {
                throw ValidationException::withMessages(['recorded_at' => 'Point predates check-in.']);
            }
            $previous = LocationPing::where('attendance_id', $shift->id)->latest('recorded_at')->first();
            if ($previous && $time->lt($previous->recorded_at->copy()->addSeconds($this->company($r)->value('location_interval_seconds')))) {
                return response()->json(['message' => 'Point is out of order or too close to the last update.'], 409);
            }
            $point = new LocationPing($data);
            $point->recorded_at = $time;
            $point->user_id = $id;
            $point->attendance_id = $shift->id;
            $point->step_m = $previous ? round($point->distanceTo($previous), 2) : 0;
            $events = [];
            foreach ($this->zones($r)->cursor() as $zone) {
                $inside = $point->distanceTo($zone) <= $zone->radius_m;
                $wasInside = $previous && $previous->distanceTo($zone) <= $zone->radius_m;
                if ($inside !== $wasInside) {
                    $events[] = ['geofence_id' => $zone->id, 'name' => $zone->name, 'type' => $inside ? 'entry' : 'exit'];
                }
            }
            $point->events = $events;
            $point->save();
            foreach ($events as $event) {
                PushAlerts::queue($id, 'geofence.'.$event['type'], $point->id, $event['geofence_id']);
            }

            return response()->json(['location' => $point], 201);
        });
    }

    private function target(Request $r): int
    {
        $data = $r->validate(['user_id' => 'sometimes|integer|min:1']);

        return $r->user()->visibleUsers()->findOrFail($data['user_id'] ?? $r->user()->id)->id;
    }

    public function latest(Request $r)
    {
        return response()->json(LocationPing::where('user_id', $this->target($r))->latest('recorded_at')->latest('id')->first());
    }

    public function live(Request $r)
    {
        $interval = $this->company($r)->value('location_interval_seconds');
        $latest = LocationPing::select('location_pings.id')->join('attendances', 'attendances.id', '=', 'location_pings.attendance_id')
            ->whereColumn('location_pings.user_id', 'users.id')->whereNull('attendances.check_out_at')
            ->where('recorded_at', '>=', now()->subSeconds(2 * $interval))->latest('recorded_at')->limit(1);
        $users = $r->user()->visibleUsers()->where('is_active', true)->select(['id', 'name'])->selectSub($latest, 'ping_id')->orderBy('id')->paginate(50);
        $points = LocationPing::whereIn('id', $users->pluck('ping_id')->filter())->get()->keyBy('id');

        return $users->through(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'location' => $points->get($u->ping_id)]);
    }

    public function history(Request $r)
    {
        $id = $this->target($r);
        $data = $r->validate(['date' => 'required|date_format:Y-m-d', 'timezone' => 'sometimes|timezone']);
        $start = Carbon::parse($data['date'], $data['timezone'] ?? 'UTC');
        $end = $start->copy()->addDay();
        $query = LocationPing::where('user_id', $id)->where('recorded_at', '>=', $start->setTimezone(config('app.timezone')))
            ->where('recorded_at', '<', $end->setTimezone(config('app.timezone')));

        return response()->json(['user_id' => $id, 'date' => $data['date'], 'timezone' => $data['timezone'] ?? 'UTC',
            'distance_m' => round((float) (clone $query)->sum('step_m'), 2),
            'timeline' => $query->orderBy('recorded_at')->orderBy('id')->paginate(100)->withQueryString()]);
    }
}
