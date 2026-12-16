<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Services\AttendanceSummary;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RosterController
{
    public function store(Request $r)
    {
        $d = $r->validate(['user_id' => 'required|integer|min:1', 'work_date' => 'required|date_format:Y-m-d', 'start' => 'required|date_format:H:i', 'end' => 'required|date_format:H:i|different:start', 'grace_minutes' => 'sometimes|integer|between:0,120', 'full_minutes' => 'sometimes|integer|between:2,1440', 'half_minutes' => 'sometimes|integer|between:1,1439', 'require_photo' => 'sometimes|boolean', 'geofence_id' => 'nullable|integer|min:1']);

        return DB::transaction(function () use ($r, $d) {
            $user = $r->user()->visibleUsers()->where('is_active', true)->lockForUpdate()->findOrFail($d['user_id']);
            $day = Carbon::parse($d['work_date'], AttendanceShift::ZONE);
            $start = $day->copy()->setTimeFromTimeString($d['start']);
            $end = $day->copy()->setTimeFromTimeString($d['end']);
            if ($end->lt($start)) {
                $end->addDay();
            }
            $full = (int) ($d['full_minutes'] ?? $start->diffInMinutes($end));
            $half = (int) ($d['half_minutes'] ?? floor($full / 2));
            if ($half < 1 || $half >= $full || $full > $start->diffInMinutes($end)) {
                throw ValidationException::withMessages(['full_minutes' => 'Require 0 < half < full <= shift duration.']);
            }
            $fence = null;
            if (isset($d['geofence_id'])) {
                $fence = DB::table('geofences')->where('company_id', $user->company_id)->select('id', 'name', 'latitude', 'longitude', 'radius_m')->find($d['geofence_id']);
                abort_unless($fence, 404);
            }
            $start->utc();
            $end->utc();
            abort_if($end->isPast() || AttendanceShift::where('user_id', $user->id)->where('work_date', '!=', $d['work_date'])->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists(), 409, 'Past or overlapping shift.');
            $shift = AttendanceShift::firstOrNew(['user_id' => $user->id, 'work_date' => $d['work_date']]);
            abort_if($shift->exists && Attendance::where('attendance_shift_id', $shift->id)->exists(), 409, 'Shift already used.');
            abort_if(Attendance::where('user_id', $user->id)->whereNull('attendance_shift_id')->where('check_in_at', '>=', $day->copy()->utc())->where('check_in_at', '<', $day->copy()->addDay()->utc())->exists(), 409, 'Attendance already recorded.');
            $shift->fill(['starts_at' => $start, 'ends_at' => $end, 'grace_minutes' => $d['grace_minutes'] ?? 0, 'full_minutes' => $full, 'half_minutes' => $half, 'require_photo' => $d['require_photo'] ?? false, 'fence' => $fence])->save();

            return response()->json($shift, $shift->wasRecentlyCreated ? 201 : 200);
        });
    }

    public function destroy(Request $r, int $id)
    {
        return DB::transaction(function () use ($r, $id) {
            $shift = AttendanceShift::whereIn('user_id', $r->user()->visibleUsers()->select('id'))->findOrFail($id);
            $r->user()->visibleUsers()->lockForUpdate()->findOrFail($shift->user_id);
            abort_if($shift->ends_at->isPast() || Attendance::where('attendance_shift_id', $id)->exists(), 409, 'Cannot remove a past or used shift.');
            $shift->delete();

            return response()->noContent();
        });
    }

    public function index(Request $r)
    {
        $d = $r->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from', 'user_id' => 'sometimes|integer']);
        $users = $r->user()->visibleUsers();
        if (isset($d['user_id'])) {
            $users->whereKey($d['user_id']);
        }

        return AttendanceShift::whereIn('user_id', $users->select('id'))->whereBetween('work_date', [$d['from'], $d['to']])->orderBy('work_date')->orderBy('id')->paginate(50);
    }

    public function report(Request $r, AttendanceSummary $summary)
    {
        $d = $r->validate(['date' => 'required|date_format:Y-m-d', 'user_id' => 'sometimes|integer']);
        $users = $r->user()->visibleUsers();
        if (isset($d['user_id'])) {
            $users->whereKey($d['user_id']);
        }
        $page = $users->select('id', 'name')->orderBy('id')->paginate(50);
        $rows = $summary->range($page->getCollection(), $d['date'], $d['date']);

        return $page->through(fn ($user) => $rows[$user->id][$d['date']]);
    }
}
