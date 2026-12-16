<?php

namespace App\Http\Controllers\Api;

use App\Models\Task;
use App\Models\User;
use App\Services\PushAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskController
{
    private function filtered(Request $r)
    {
        $data = $r->validate(['scope' => 'sometimes|in:mine,team', 'assigned_to' => 'sometimes|integer|min:1', 'priority' => 'sometimes|in:low,normal,high,urgent']);
        $query = Task::visibleTo($r->user());
        if (isset($data['assigned_to'])) {
            $query->where('assigned_to', $data['assigned_to']);
        } elseif (($data['scope'] ?? 'mine') === 'mine') {
            $query->where('assigned_to', $r->user()->id);
        }
        if (isset($data['priority'])) {
            $query->where('priority', $data['priority']);
        }

        return $query;
    }

    public function index(Request $r)
    {
        $data = $r->validate(['status' => 'sometimes|in:pending,in_progress,completed,cancelled']);

        return $this->filtered($r)->where($data)->latest('id')->paginate(20)->withQueryString();
    }

    public function show(Request $r, int $task)
    {
        return Task::visibleTo($r->user())->findOrFail($task);
    }

    public function alerts(Request $r)
    {
        return $this->filtered($r)->open()->where('due_at', '<', now())->orderBy('due_at')->orderBy('id')->paginate(20)->withQueryString();
    }

    public function report(Request $r)
    {
        $d = $r->validate(['from' => 'required_with:to|date_format:Y-m-d', 'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from']);
        $query = $this->filtered($r);

        if (isset($d['from'])) {
            $query->where('created_at', '>=', Carbon::parse($d['from']))->where('created_at', '<', Carbon::parse($d['to'])->addDay());
        }

        return $query->performance()->orderBy('assigned_to')->paginate(50)->withQueryString();
    }

    public function store(Request $r)
    {
        $this->authorizeAssignment($r);
        $id = $r->validate(['assigned_to' => 'required|integer|min:1'])['assigned_to'];

        return response()->json($this->assign($r, [$id])[0], 201);
    }

    public function bulk(Request $r)
    {
        $this->authorizeAssignment($r);
        $ids = $r->validate(['assigned_to' => 'required|array|list|min:1|max:100', 'assigned_to.*' => 'required|integer|min:1|distinct'])['assigned_to'];

        return response()->json(['tasks' => $this->assign($r, $ids)], 201);
    }

    private function authorizeAssignment(Request $r): void
    {
        abort_unless(in_array($r->user()->role, ['manager', 'admin'], true), 403);
    }

    private function assign(Request $r, array $ids): array
    {
        $d = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:10000', 'priority' => 'sometimes|in:low,normal,high,urgent', 'scheduled_at' => 'nullable|date', 'due_at' => 'nullable|date',
            'require_proof' => 'sometimes|boolean', 'require_otp' => 'sometimes|boolean', 'geofence_id' => 'nullable|integer|min:1',
            'fields' => 'nullable|array|list|max:30', 'fields.*' => 'required|array:key,label,type,required',
            'fields.*.key' => ['required', 'string', 'distinct', 'regex:/^[a-z][a-z0-9_]{0,39}$/D'],
            'fields.*.label' => 'required|string|max:100', 'fields.*.type' => 'required|in:text,number,boolean', 'fields.*.required' => 'sometimes|boolean']);
        foreach (['scheduled_at', 'due_at'] as $key) {
            if (isset($d[$key])) {
                $d[$key] = Carbon::parse($d[$key])->utc()->startOfSecond();
            }
        }
        if (isset($d['due_at'],$d['scheduled_at']) && $d['due_at']->lt($d['scheduled_at'])) {
            throw ValidationException::withMessages(['due_at' => 'Deadline precedes scheduled start.']);
        }
        $actor = $r->user();
        if (isset($d['geofence_id'])) {
            $zone = DB::table('geofences')->where('company_id', $actor->company_id)->select('id', 'name', 'latitude', 'longitude', 'radius_m')->find($d['geofence_id']);
            abort_unless($zone, 404);
            $d['fence'] = (array) $zone;
        }
        unset($d['geofence_id']);

        return DB::transaction(function () use ($actor, $ids, $d) {
            $users = $actor->visibleUsers()->where('is_active', true)->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($users->count() === count($ids), 404, 'Assignee unavailable.');
            $tasks = [];
            foreach ($ids as $id) {
                if (($d['require_otp'] ?? false) && $actor->id == $id && ! User::where('company_id', $actor->company_id)->where('is_active', true)->where('role', 'admin')->where('id', '!=', $id)->exists()) {
                    throw ValidationException::withMessages(['require_otp' => 'A separate active admin must be able to issue the code.']);
                }
                $task = Task::create($d + ['assigned_to' => $id, 'created_by' => $actor->id, 'status' => 'pending', 'priority' => 'normal'])->refresh();
                $tasks[] = $task;
                PushAlerts::queue($task->assigned_to, 'task.assigned', $task->id);
            }

            return $tasks;
        });
    }

    public function update(Request $r, int $task, TaskCompletionController $completion)
    {
        $status = $r->validate(['status' => 'required|in:pending,in_progress,completed,cancelled'])['status'];
        if ($status === 'completed') {
            return $completion->complete($r, $task);
        }

        return DB::transaction(function () use ($r, $task, $status) {
            $item = Task::visibleTo($r->user())->lockForUpdate()->findOrFail($task);
            abort_unless(in_array($item->status, ['pending', 'in_progress'], true), 409, 'Task already closed.');
            abort_if($status === 'in_progress' && $item->scheduled_at?->isFuture(), 409, 'Task has not started yet.');
            $item->status = $status;
            $item->completed_at = null;
            if ($status === 'cancelled') {
                $item->clearOtp();
            }
            $item->save();

            return $item;
        });
    }
}
