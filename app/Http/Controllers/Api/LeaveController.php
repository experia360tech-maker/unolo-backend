<?php

namespace App\Http\Controllers\Api;

use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\PushAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveController
{
    private function visible(User $actor)
    {
        return LeaveRequest::whereIn('user_id', $actor->visibleUsers()->select('id'));
    }

    public function index(Request $r)
    {
        $data = $r->validate(['scope' => 'sometimes|in:mine,team', 'status' => 'sometimes|in:approved,pending,rejected,cancelled', 'user_id' => 'sometimes|integer|min:1']);
        $query = $this->visible($r->user());
        if (isset($data['user_id'])) {
            $query->where('user_id', $data['user_id']);
        } elseif (($data['scope'] ?? 'mine') === 'mine') {
            $query->where('user_id', $r->user()->id);
        }
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        return $query->latest('id')->paginate(20)->withQueryString();
    }

    public function show(Request $r, int $leave)
    {
        return $this->visible($r->user())->findOrFail($leave);
    }

    public function calendar(Request $r)
    {
        $d = $r->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);

        return $this->visible($r->user())->where('status', 'approved')->overlapping($d['from'], $d['to'])->select('id', 'user_id', 'start_date', 'end_date')->orderBy('start_date')->orderBy('id')->paginate(100)->withQueryString();
    }

    public function store(Request $r)
    {
        $d = $r->validate(['leave_type' => 'required|string|max:60', 'start_date' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01', 'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date|before_or_equal:9999-12-31', 'reason' => 'nullable|string|max:2000']);

        return DB::transaction(function () use ($r, $d) {
            $actor = $r->user();
            DB::table('companies')->where('id', $actor->company_id)->lockForUpdate()->first();
            $user = User::lockForUpdate()->findOrFail($actor->id);
            $policies = LeavePolicy::where('company_id', $user->company_id)->get();
            $policy = $policies->firstWhere('leave_type', '===', mb_strtolower($d['leave_type']));
            if ($policies->isNotEmpty() && ! $policy?->active) {
                throw ValidationException::withMessages(['leave_type' => 'Select an active company leave type.']);
            }
            $leave = new LeaveRequest($d + ['user_id' => $user->id, 'status' => 'pending', 'stage' => 'single']);
            if ($leave->days > 366) {
                throw ValidationException::withMessages(['end_date' => 'Apply for at most 366 calendar days at once.']);
            }
            $reserved = LeaveRequest::where('user_id', $user->id)->reserved();
            abort_if((clone $reserved)->overlapping($d['start_date'], $d['end_date'])->exists(), 409, 'Dates overlap an approved or pending request.');
            if ($policy) {
                $leave->leave_type = $policy->leave_type;
                if ($policy->two_step) {
                    $manager = $user->employee?->manager_id;
                    abort_unless($manager && User::where('company_id', $user->company_id)->where('is_active', true)->whereIn('role', ['admin', 'manager'])->whereKey($manager)->exists(), 409, 'Assign an active reporting manager first.');
                    abort_unless(User::where('company_id', $user->company_id)->where('role', 'admin')->where('is_active', true)->whereNotIn('id', [$user->id, $manager])->exists(), 409, 'A separate active admin is required for final approval.');
                    $leave->stage = 'manager';
                }
                for ($year = $leave->start_date->year; $year <= $leave->end_date->year; $year++) {
                    $held = (clone $reserved)->overlapping("$year-01-01", "$year-12-31")->get()->filter(fn ($row) => mb_strtolower($row->leave_type) === $policy->leave_type)->sum(fn ($row) => $row->daysInYear($year));
                    abort_if($held + $leave->daysInYear($year) > $policy->annual_days, 409, "Insufficient leave balance for $year.");
                }
            }
            $leave->recordAction($user, 'submitted');
            $leave->save();

            return response()->json($leave, 201);
        });
    }

    public function review(Request $r, int $id)
    {
        $d = $r->validate(['status' => 'required|in:approved,rejected', 'review_note' => 'nullable|required_if:status,rejected|string|max:1000']);

        return $this->transition($r->user(), $id, $d['status'], $d['review_note'] ?? null);
    }

    public function cancel(Request $r, int $id)
    {
        $d = $r->validate(['note' => 'nullable|string|max:1000']);

        return $this->transition($r->user(), $id, 'cancelled', $d['note'] ?? null);
    }

    private function transition(User $actor, int $id, string $decision, ?string $note)
    {
        return DB::transaction(function () use ($actor, $id, $decision, $note) {
            $ownerId = $this->visible($actor)->findOrFail($id)->user_id;
            $owner = $actor->visibleUsers()->lockForUpdate()->findOrFail($ownerId);
            $leave = LeaveRequest::lockForUpdate()->findOrFail($id);
            if ($decision === 'cancelled') {
                abort_unless($actor->role === 'admin' || $actor->is($owner), 403);
                abort_unless(in_array($leave->status, ['pending', 'approved'], true), 409, 'Request already closed.');
                abort_if($leave->status === 'approved' && $actor->role !== 'admin' && $leave->start_date->toDateString() <= now('Asia/Kolkata')->toDateString(), 409, 'Ask an admin to cancel started leave.');
            } else {
                abort_if($actor->is($owner) || ! in_array($actor->role, ['admin', 'manager'], true), 403);
                abort_unless($leave->status === 'pending', 409, 'Request already closed.');
                if ($leave->stage === 'manager') {
                    abort_unless($owner->employee?->manager_id == $actor->id, 403);
                }
                if ($leave->stage === 'admin') {
                    abort_unless($actor->role === 'admin' && $leave->reviewed_by != $actor->id, 403);
                }
                $leave->reviewed_by = $actor->id;
                $leave->review_note = $note;
            }
            if ($leave->stage === 'manager' && $decision === 'approved') {
                $leave->stage = 'admin';
                $decision = 'manager_approved';
            } else {
                $leave->status = $decision;
                $leave->stage = null;
            }
            $leave->recordAction($actor, $decision, $note);
            $leave->save();
            if ($decision !== 'cancelled') {
                PushAlerts::queue($owner->id, 'leave.'.$decision, $leave->id);
            }

            return $leave;
        });
    }
}
