<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\LocationPing;
use App\Models\Task;
use App\Services\EmployeeReport;
use App\Services\ReportDownload;
use App\Services\SalesPerformance;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ReportController
{
    public function __construct(private EmployeeReport $report) {}

    private function users(Request $r)
    {
        $data = $r->validate(['scope' => 'sometimes|in:mine,team', 'user_id' => 'sometimes|integer|min:1']);
        $actor = $r->user();
        $users = $actor->visibleUsers();
        if (($data['scope'] ?? 'team') === 'mine') {
            $users->whereKey($actor->id);
        }
        if (isset($data['user_id'])) {
            $users->whereKey($data['user_id']);
            abort_unless((clone $users)->exists(), 404);
        } elseif (($data['scope'] ?? 'team') === 'team') {
            $users->reportable();
        }

        return $users->select('id', 'company_id', 'name', 'is_active');
    }

    public function dashboard(Request $r)
    {
        $data = $r->validate(['date' => 'sometimes|date_format:Y-m-d']);
        $date = $data['date'] ?? now(AttendanceShift::ZONE)->toDateString();
        $users = $this->users($r);
        $total = (clone $users)->count();
        $active = $users->where('is_active', true);
        $ids = (clone $active)->select('id');
        $working = Attendance::whereIn('user_id', clone $ids)->whereNull('check_out_at');
        $interval = DB::table('companies')->where('id', $r->user()->company_id)->value('location_interval_seconds');
        $live = LocationPing::whereIn('attendance_id', (clone $working)->select('id'))->whereIn('user_id', clone $ids)
            ->where('recorded_at', '>=', now()->subSeconds(2 * $interval))->distinct()->count('user_id');
        $backlog = Task::whereIn('assigned_to', clone $ids)->open();
        $current = ['working' => (clone $working)->distinct()->count('user_id'), 'live_locations' => $live,
            'open_tasks' => (clone $backlog)->count(), 'overdue_tasks' => $backlog->where('due_at', '<', now())->count()];
        $metrics = ['present_days', 'absent_days', 'leave_days', 'scheduled_days', 'unscheduled_days', 'late_days', 'early_days', 'worked_minutes', 'tasks_total', 'tasks_pending', 'tasks_in_progress', 'tasks_completed', 'tasks_cancelled', 'tasks_overdue', 'visits', 'distance_m', 'expense_count', 'expense_total', 'expense_pending', 'expense_approved', 'expense_rejected', ...SalesPerformance::TOTALS];
        $totals = array_fill_keys($metrics, 0);
        $goals = [];
        foreach (SalesPerformance::GOALS as $metric => $_) {
            $goals[$metric] = ['employees' => 0, 'target' => 0, 'actual' => 0];
        }
        $count = 0;
        $active->chunkById(100, function ($users) use (&$totals, &$goals, &$count, $metrics, $date) {
            $count += $users->count();
            $rows = $this->report->rows($users, $date, $date);
            foreach ($metrics as $key) {
                $totals[$key] += $rows->sum($key);
            }
            foreach (SalesPerformance::GOALS as $metric => [$target]) {
                $assigned = $rows->whereNotNull($target);
                $goals[$metric]['employees'] += $assigned->count();
                $goals[$metric]['target'] += $assigned->sum($target);
                $goals[$metric]['actual'] += $assigned->sum($metric);
            }
        });
        foreach ($goals as $metric => $goal) {
            $goals[$metric]['achievement_percent'] = $goal['target'] ? round(100 * $goal['actual'] / $goal['target'], 2) : null;
        }
        $totals['targets'] = $goals;
        foreach ($totals as $key => $value) {
            if (is_float($value)) {
                $totals[$key] = round($value, 2);
            }
        }
        $eligible = $totals['tasks_total'] - $totals['tasks_cancelled'];
        $totals['completion_percent'] = $eligible ? round(100 * $totals['tasks_completed'] / $eligible, 2) : null;

        return response()->json(['date' => $date, 'timezone' => AttendanceShift::ZONE, 'employees' => ['total' => $total, 'active' => $count, 'inactive' => $total - $count], 'current' => $current, 'daily' => $totals]);
    }

    private function period(Request $r): array
    {
        $data = $r->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        if (Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) >= 31) {
            throw ValidationException::withMessages(['to' => 'Select at most 31 calendar days.']);
        }

        return [$data['from'], $data['to']];
    }

    public function performance(Request $r)
    {
        [$from,$to] = $this->period($r);
        $page = $this->users($r)->orderBy('id')->paginate(50)->withQueryString();
        $page->setCollection($this->report->rows($page->getCollection(), $from, $to));

        return response()->json(['from' => $from, 'to' => $to, 'timezone' => AttendanceShift::ZONE] + $page->toArray());
    }

    public function latest(Request $r)
    {
        $company = $r->user()->company_id;
        abort_unless(in_array((string) $company, config('reports.daily_companies'), true), 404);
        $file = "reports/company-$company.csv";
        $storage = Storage::disk('local');
        abort_unless($storage->exists($file), 404);

        return $storage->download($file, 'daily-performance.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function export(Request $r, ReportDownload $download)
    {
        [$from,$to] = $this->period($r);
        $data = $r->validate(['format' => 'sometimes|in:csv,excel']);
        $users = $this->users($r);

        return $download->stream($users,$from,$to,$data['format'] ?? 'csv');
    }
}
