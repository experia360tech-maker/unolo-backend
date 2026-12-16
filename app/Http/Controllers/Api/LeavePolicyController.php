<?php

namespace App\Http\Controllers\Api;

use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeavePolicyController
{
    public function index(Request $r)
    {
        return LeavePolicy::where('company_id', $r->user()->company_id)->orderBy('leave_type')->get();
    }

    public function save(Request $r, ?int $id = null)
    {
        $data = $r->validate(['leave_type' => $id === null ? 'required|string|max:60' : 'prohibited', 'annual_days' => ($id === null ? 'required' : 'sometimes').'|integer|between:1,366', 'two_step' => 'sometimes|boolean', 'active' => 'sometimes|boolean']);

        return DB::transaction(function () use ($r, $id, $data) {
            $company = $r->user()->company_id;
            DB::table('companies')->where('id', $company)->lockForUpdate()->first();
            $policies = LeavePolicy::where('company_id', $company);
            if ($id === null) {
                $data['leave_type'] = mb_strtolower($data['leave_type']);
                abort_if($policies->where('leave_type', $data['leave_type'])->exists(), 409, 'Leave type already exists.');
                $policy = new LeavePolicy;
                $policy->company_id = $company;
            } else {
                unset($data['leave_type']);
                $policy = $policies->findOrFail($id);
            }
            $policy->fill($data)->save();

            return response()->json($policy->refresh(), $id === null ? 201 : 200);
        });
    }

    public function balances(Request $r)
    {
        $data = $r->validate(['user_id' => 'sometimes|integer|min:1', 'year' => 'sometimes|integer|between:1900,9999']);
        $user = $r->user()->visibleUsers()->findOrFail($data['user_id'] ?? $r->user()->id);
        $year = (int) ($data['year'] ?? now('Asia/Kolkata')->year);
        $requests = LeaveRequest::where('user_id', $user->id)->reserved()->overlapping("$year-01-01", "$year-12-31")->get()->groupBy(fn ($leave) => mb_strtolower($leave->leave_type));
        $balances = $this->index($r)->map(function ($policy) use ($requests, $year) {
            $rows = $requests->get($policy->leave_type, collect());
            $used = $rows->where('status', 'approved')->sum(fn ($row) => $row->daysInYear($year));
            $pending = $rows->where('status', 'pending')->sum(fn ($row) => $row->daysInYear($year));

            return ['leave_type' => $policy->leave_type, 'active' => $policy->active, 'annual_days' => $policy->annual_days, 'approved_days' => $used, 'pending_days' => $pending, 'available_days' => max(0, $policy->annual_days - $used - $pending)];
        });

        return response()->json(['user_id' => $user->id, 'year' => $year, 'balances' => $balances]);
    }
}
