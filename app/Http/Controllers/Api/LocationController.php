<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\LocationPing;
use App\Services\PushAlerts;
use App\Services\SiteTracking;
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

    private const LABELS = ['site_type' => 'sometimes|in:office,warehouse,customer,other', 'site_group' => 'nullable|string|max:100'];

    private const SITE = ['address' => 'nullable|string|max:2000', 'name' => 'required|string|max:100', 'radius_m' => 'required|integer|between:10,50000'];

    public function fences(Request $r)
    {
        $filters = $r->validate(self::LABELS);

        return $this->zones($r)->where($filters)->orderBy('id')->paginate(50)->withQueryString();
    }

    public function createFence(Request $r)
    {
        $data = $r->validate(self::COORDINATES + self::SITE + self::LABELS);
        $id = $this->zones($r)->insertGetId($data + ['company_id' => $r->user()->company_id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json($this->zones($r)->find($id), 201);
    }

    public function updateFence(Request $r, int $id)
    {
        $rules = array_map(fn ($rule) => 'sometimes|'.$rule, self::COORDINATES + self::SITE);
        $data = $r->validate($rules + self::LABELS);
        if (! $data) {
            throw ValidationException::withMessages(['site' => 'Supply at least one site field.']);
        }

        return DB::transaction(function () use ($r, $id, $data) {
            $query = $this->zones($r)->where('id', $id);
            $site = (clone $query)->lockForUpdate()->first();
            abort_unless($site, 404);
            foreach (['latitude', 'longitude', 'radius_m'] as $field) {
                if (isset($data[$field]) && $data[$field] != $site->$field) {
                    SiteTracking::closeForSite($id, 'boundary_changed');
                    break;
                }
            }
            $query->update($data + ['updated_at' => now()]);

            return response()->json($query->first());
        });
    }

    public function deleteFence(Request $r, int $id)
    {
        return DB::transaction(function () use ($r, $id) {
            abort_unless($this->zones($r)->where('id', $id)->delete(), 404);
            SiteTracking::closeForSite($id, 'site_deleted');

            return response()->noContent();
        });
    }

    public function stays(Request $r)
    {
        $d = $r->validate([
            'user_id' => 'sometimes|integer|min:1',
            'geofence_id' => 'sometimes|integer|min:1',
            'date' => 'sometimes|date_format:Y-m-d',
        ] + self::LABELS);
        $query = DB::table('site_stays as s')->join('attendances as a', 'a.id', '=', 's.attendance_id')
            ->whereIn('a.user_id', $r->user()->visibleUsers()->select('id'))
            ->select('s.*', 'a.user_id', 'a.check_out_at');
        if (isset($d['date'])) {
            $start = Carbon::parse($d['date'], 'Asia/Kolkata')->utc();
            $query->where('s.entered_at', '>=', $start)->where('s.entered_at', '<', $start->copy()->addDay());
            unset($d['date']);
        }

        return $query->where($d)->orderByDesc('s.entered_at')->orderByDesc('s.id')->paginate(50)->withQueryString()
            ->through(function ($stay) {
                if ($stay->check_out_at && ! $stay->end_reason) {
                    $stay->end_reason = 'checkout';
                }
                unset($stay->check_out_at);
                $stay->duration_seconds = (int) Carbon::parse($stay->entered_at)->diffInSeconds($stay->exited_at ?? $stay->last_inside_at);

                return $stay;
            });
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
            $events = (new SiteTracking)->record($point, $r->user()->company_id);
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
