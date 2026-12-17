<?php

namespace App\Http\Controllers\Api;

use App\Services\TargetProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TargetController
{
    private const PERIOD = ['period' => 'required|in:daily,weekly,monthly', 'date' => 'required|date_format:Y-m-d'];

    public function save(Request $request)
    {
        $actor = $request->user();
        abort_unless(in_array($actor->role, ['admin', 'manager'], true), 403);
        $data = $request->validate(self::PERIOD + [
            'user_id' => 'required_without:team_id|prohibits:team_id|integer|min:1',
            'team_id' => 'required_without:user_id|integer|min:1',
            'sales_paise' => 'nullable|integer|between:1,9000000000000000',
            'collections_paise' => 'nullable|integer|between:1,9000000000000000',
            'visits' => 'nullable|integer|between:1,1000000',
        ]);
        $metrics = Arr::only($data, TargetProgress::METRICS);
        if (! $metrics) {
            throw ValidationException::withMessages(['targets' => 'Send at least one metric.']);
        }
        $range = new TargetProgress($data['period'], $data['date']);
        $key = $range->key() + Arr::only($data, ['user_id', 'team_id']);

        return DB::transaction(function () use ($actor, $key, $metrics, $range) {
            if (isset($key['team_id'])) {
                abort_unless($actor->role === 'admin', 403);
                abort_unless(DB::table('teams')->where('company_id', $actor->company_id)->lockForUpdate()->find($key['team_id']), 404);
            } else {
                abort_if($actor->role === 'manager' && $actor->id == $key['user_id'], 403);
                $actor->visibleUsers()->reportable()->where('is_active', true)->lockForUpdate()->findOrFail($key['user_id']);
            }
            abort_if($range->until->isPast(), 409, 'This target period has ended.');
            $query = DB::table('performance_targets')->where($key);
            $values = $metrics + ['updated_by' => $actor->id, 'updated_at' => now()];
            if ($query->exists()) {
                $query->update($values);
            } else {
                DB::table('performance_targets')->insert($key + $values + ['created_at' => now()]);
            }

            return response()->json(DB::table('performance_targets')->where($key)->first());
        });
    }

    public function index(Request $request)
    {
        $actor = $request->user();
        $data = $request->validate(self::PERIOD + [
            'scope' => 'sometimes|in:employees,teams',
            'user_id' => 'sometimes|integer|min:1',
            'team_id' => 'sometimes|integer|min:1',
        ]);
        $teams = ($data['scope'] ?? 'employees') === 'teams';
        if ($teams) {
            abort_unless($actor->role === 'admin', 403);
            abort_if(isset($data['user_id']), 422, 'Use team_id for team summaries.');
            $query = DB::table('teams')->where('company_id', $actor->company_id);
        } else {
            $query = $actor->visibleUsers()->reportable();
            if (isset($data['team_id'])) {
                $query->whereHas('employee', fn ($q) => $q->where('team_id', $data['team_id']));
            }
        }
        $subject = $teams ? 'team_id' : 'user_id';
        if (isset($data[$subject])) {
            $query->where('id', $data[$subject]);
        }
        $page = $query->select('id', 'name')->orderBy('id')->paginate(50)->withQueryString();

        return (new TargetProgress($data['period'], $data['date']))->report($actor, $subject, $page);
    }
}
