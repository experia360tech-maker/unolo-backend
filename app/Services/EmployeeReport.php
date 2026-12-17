<?php

namespace App\Services;

use App\Models\AttendanceShift;
use App\Models\Expense;
use App\Models\LocationPing;
use App\Models\Task;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class EmployeeReport
{
    public const COLUMNS = ['user_id', 'name', 'active', 'attendance_status', 'present_days', 'absent_days', 'leave_days', 'scheduled_days', 'unscheduled_days', 'full_days', 'half_days', 'late_days', 'early_days', 'worked_minutes', 'tasks_total', 'tasks_pending', 'tasks_in_progress', 'tasks_completed', 'tasks_cancelled', 'tasks_overdue', 'tasks_on_time', 'tasks_late', 'completion_percent', 'gps_samples', 'distance_m', 'last_ping_utc', 'visits', 'customers_visited', 'expense_count', 'expense_total', 'expense_pending', 'expense_approved', 'expense_rejected', ...SalesPerformance::COLUMNS];

    public function __construct(private AttendanceSummary $attendance, private SalesPerformance $sales) {}

    public function rows(Collection $users, string $from, string $to): Collection
    {
        if ($users->isEmpty()) {
            return collect();
        }
        $ids = $users->pluck('id');
        $start = Carbon::parse($from, AttendanceShift::ZONE)->utc();
        $end = Carbon::parse($to, AttendanceShift::ZONE)->addDay()->utc();
        $days = $this->attendance->range($users, $from, $to);
        $tasks = Task::whereIn('assigned_to', $ids)->where('created_at', '>=', $start)->where('created_at', '<', $end)->performance()->get()->keyBy('assigned_to');
        $travel = LocationPing::whereIn('user_id', $ids)->where('recorded_at', '>=', $start)->where('recorded_at', '<', $end)
            ->selectRaw('user_id, count(*) as samples, sum(step_m) as metres, max(recorded_at) as last_ping')->groupBy('user_id')->get()->keyBy('user_id');
        $visits = Visit::whereIn('user_id', $ids)->where('check_in_at', '>=', $start)->where('check_in_at', '<', $end)
            ->whereHas('client', fn ($q) => $q->whereIn('owner_id', User::where('company_id', $users->first()->company_id)->select('id')))
            ->selectRaw('user_id, count(*) as visits, count(distinct client_id) as customers')->groupBy('user_id')->get()->keyBy('user_id');
        $sales = $this->sales->rows($ids, $start, $end, $from, $to, $visits);
        $expenses = Expense::whereIn('user_id', $ids)->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to)
            ->selectRaw("user_id, count(*) as claims, sum(amount) as claimed,
 sum(case when status='approved' then amount else 0 end) as approved,
 sum(case when status='pending' then amount else 0 end) as pending,
 sum(case when status='rejected' then amount else 0 end) as rejected")->groupBy('user_id')->get()->keyBy('user_id');

        return $users->map(function ($user) use ($days, $tasks, $travel, $visits, $expenses, $sales) {
            $id = $user->id;
            $daily = collect($days[$id]);
            $statuses = $daily->countBy('status');
            $task = $tasks->get($id);
            $trip = $travel->get($id);
            $expense = $expenses->get($id);
            $visit = $visits->get($id);
            $eligible = (int) $task?->total - (int) $task?->cancelled;

            return [
                'user_id' => $id, 'name' => $user->name, 'active' => (int) $user->is_active,
                'attendance_status' => $daily->count() === 1 ? $daily->first()['status'] : null,
                'present_days' => $daily->whereNotNull('first_in')->count(),
                'absent_days' => $statuses->get('absent', 0), 'leave_days' => $statuses->get('on_leave', 0),
                'scheduled_days' => $statuses->get('scheduled', 0), 'unscheduled_days' => $statuses->get('unscheduled', 0),
                'full_days' => $statuses->get('full_day', 0), 'half_days' => $statuses->get('half_day', 0),
                'late_days' => $daily->where('late_minutes', '>', 0)->count(), 'early_days' => $daily->where('early_minutes', '>', 0)->count(),
                'worked_minutes' => $daily->sum('worked_minutes'),
                'tasks_total' => (int) $task?->total, 'tasks_pending' => (int) $task?->pending, 'tasks_in_progress' => (int) $task?->in_progress,
                'tasks_completed' => (int) $task?->completed, 'tasks_cancelled' => (int) $task?->cancelled,
                'tasks_overdue' => (int) $task?->overdue_count, 'tasks_on_time' => (int) $task?->on_time, 'tasks_late' => (int) $task?->completed_late,
                'completion_percent' => $eligible ? round(100 * $task->completed / $eligible, 2) : null,
                'gps_samples' => (int) $trip?->samples, 'distance_m' => round((float) $trip?->metres, 2), 'last_ping_utc' => $trip?->last_ping,
                'visits' => (int) $visit?->visits, 'customers_visited' => (int) $visit?->customers,
                'expense_count' => (int) $expense?->claims, 'expense_total' => round((float) $expense?->claimed, 2),
                'expense_pending' => round((float) $expense?->pending,2), 'expense_approved' => round((float) $expense?->approved,2), 'expense_rejected' => round((float) $expense?->rejected,2),
            ] + $sales->get($id);
        });
    }
}
