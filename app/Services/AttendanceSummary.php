<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AttendanceSummary
{
    public function range(Collection $users, string $from, string $to): array
    {
        $ids = $users->pluck('id');
        $start = Carbon::parse($from, AttendanceShift::ZONE);
        $end = Carbon::parse($to, AttendanceShift::ZONE)->addDay();
        $shifts = AttendanceShift::whereIn('user_id', $ids)->whereBetween('work_date', [$from, $to])->get()->keyBy('id');
        $byDay = $shifts->keyBy(fn ($s) => $s->user_id.'-'.$s->work_date);
        $sessions = Attendance::whereIn('user_id', $ids)->where(function ($q) use ($shifts, $start, $end) {
            $q->whereIn('attendance_shift_id', $shifts->keys())->orWhere(fn ($q) => $q->whereNull('attendance_shift_id')->where('check_in_at', '>=', $start->copy()->utc())->where('check_in_at', '<', $end->copy()->utc()));
        })->orderBy('check_in_at')->orderBy('id')->get()->groupBy(function ($a) use ($shifts) {
            $date = $shifts->get($a->attendance_shift_id)?->work_date ?? $a->check_in_at->copy()->tz(AttendanceShift::ZONE)->toDateString();

            return $a->user_id.'-'.$date;
        });
        $approved = LeaveRequest::whereIn('user_id', $ids)->where('status', 'approved')->overlapping($from, $to)->get();
        $leave = [];
        foreach ($approved as $item) {
            for ($date = max($item->start_date->toDateString(), $from); $date <= min($item->end_date->toDateString(), $to); $date = Carbon::parse($date)->addDay()->toDateString()) {
                $leave[$item->user_id.'-'.$date] = true;
            }
        }
        $result = [];
        foreach ($users as $user) {
            for ($day = $start->copy(); $day->lt($end); $day->addDay()) {
                $date = $day->toDateString();
                $key = $user->id.'-'.$date;
                $result[$user->id][$date] = $this->summary($user, $byDay->get($key), $sessions->get($key, collect()), isset($leave[$key]));
            }
        }

        return $result;
    }

    private function summary(User $user, ?AttendanceShift $shift, Collection $rows, bool $onLeave): array
    {
        $first = $rows->first()?->check_in_at;
        $last = $rows->last()?->check_out_at;
        $minutes = (int) floor($rows->sum(fn ($a) => $a->check_in_at->diffInSeconds($a->check_out_at ?? now())) / 60);
        $status = match (true) {
            ! $first && $onLeave => 'on_leave',
            ! $first && ! $shift => 'unscheduled',
            ! $first => $shift->ends_at->isPast() ? 'absent' : 'scheduled',
            ! $last => 'working',
            $minutes >= ($shift?->full_minutes ?? 480) => 'full_day',
            $minutes >= ($shift?->half_minutes ?? 240) => 'half_day',
            default => 'short_day'
        };

        return ['user_id' => $user->id, 'name' => $user->name, 'shift_id' => $shift?->id, 'first_in' => $first, 'last_out' => $last, 'worked_minutes' => $minutes, 'status' => $status,
            'late_minutes' => $shift && $first ? max(0, (int) $shift->starts_at->copy()->addMinutes($shift->grace_minutes)->diffInMinutes($first)) : null,
            'early_minutes' => $shift && $last ? max(0, (int) $last->diffInMinutes($shift->ends_at)) : null];
    }
}
