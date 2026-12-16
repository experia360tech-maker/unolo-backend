<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\LocationPing;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceCorrectionController
{
    public function index(Request $r)
    {
        $data = $r->validate(['status' => 'sometimes|in:pending,approved,rejected']);

        return DB::table('attendance_corrections as c')->join('attendances as a', 'a.id', '=', 'c.attendance_id')->whereIn('a.user_id', $r->user()->visibleUsers()->select('id'))->where($data)->select('c.*', 'a.user_id')->orderByDesc('c.id')->paginate(25);
    }

    private function validateTimes(Attendance $session, Carbon $in, Carbon $out): void
    {
        if (! $in->copy()->tz(AttendanceShift::ZONE)->isSameDay($session->check_in_at->copy()->tz(AttendanceShift::ZONE)) || $in->diffInHours($out) > 24) {
            throw ValidationException::withMessages(['check_in_at' => 'Keep the original local check-in date and a duration of at most 24 hours.']);
        }
        abort_if(Attendance::where('user_id', $session->user_id)->where('id', '!=', $session->id)->where('check_in_at', '<', $out)->where(fn ($q) => $q->whereNull('check_out_at')->orWhere('check_out_at', '>', $in))->exists(), 409, 'Overlapping attendance.');
        abort_if(LocationPing::where('attendance_id', $session->id)->where(fn ($q) => $q->where('recorded_at', '<', $in)->orWhere('recorded_at', '>', $out))->exists(), 409, 'Recorded locations fall outside these times.');
    }

    public function store(Request $r, int $id)
    {
        $d = $r->validate(['check_in_at' => 'required|date_format:Y-m-d H:i:s', 'check_out_at' => 'required|date_format:Y-m-d H:i:s|after:check_in_at|before_or_equal:now', 'reason' => 'required|string|max:1000']);

        return DB::transaction(function () use ($r, $id, $d) {
            User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            $a = Attendance::where('user_id', $r->user()->id)->lockForUpdate()->findOrFail($id);
            abort_if(DB::table('attendance_corrections')->where('attendance_id', $id)->where('status', 'pending')->exists(), 409, 'Correction already pending.');
            $this->validateTimes($a, Carbon::parse($d['check_in_at']), Carbon::parse($d['check_out_at']));
            $key = DB::table('attendance_corrections')->insertGetId(['attendance_id' => $id, 'original_in' => $a->check_in_at, 'original_out' => $a->check_out_at, 'requested_in' => $d['check_in_at'], 'requested_out' => $d['check_out_at'], 'reason' => $d['reason'], 'created_at' => now(), 'updated_at' => now()]);

            return response()->json(DB::table('attendance_corrections')->find($key), 201);
        });
    }

    public function review(Request $r, int $id)
    {
        $actor = $r->user();
        abort_unless(in_array($actor->role, ['manager', 'admin'], true), 403);
        $d = $r->validate(['status' => 'required|in:approved,rejected', 'review_note' => 'nullable|required_if:status,rejected|string|max:1000']);

        return DB::transaction(function () use ($actor, $id, $d) {
            $item = DB::table('attendance_corrections')->where('id', $id)->first();
            abort_unless($item, 404);
            $owner = Attendance::findOrFail($item->attendance_id)->user_id;
            abort_if($owner == $actor->id, 403);
            $actor->visibleUsers()->lockForUpdate()->findOrFail($owner);
            $a = Attendance::lockForUpdate()->findOrFail($item->attendance_id);
            $item = DB::table('attendance_corrections')->where('id', $id)->lockForUpdate()->first();
            abort_unless($item->status === 'pending', 409, 'Already reviewed.');
            if ($d['status'] === 'approved') {
                abort_if($item->original_in != $a->getRawOriginal('check_in_at') || $item->original_out != $a->getRawOriginal('check_out_at'), 409, 'Session changed. Reject and resubmit.');
                $this->validateTimes($a, Carbon::parse($item->requested_in), Carbon::parse($item->requested_out));
                $a->update(['check_in_at' => $item->requested_in, 'check_out_at' => $item->requested_out]);
            }
            DB::table('attendance_corrections')->where('id', $id)->update($d + ['reviewed_by' => $actor->id, 'updated_at' => now()]);

            return response()->json(DB::table('attendance_corrections')->find($id));
        });
    }
}
