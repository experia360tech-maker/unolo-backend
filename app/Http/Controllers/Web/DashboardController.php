<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\Task;
use App\Models\User;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $company = auth()->user()->company_id;
        $members = User::select('id')->where('company_id', $company);

        return view('dashboard', [
            'employees' => User::where('company_id', $company)->where('role', 'employee')->count(),
            'present' => Attendance::whereIn('user_id', $members)->whereDate('check_in_at', today())->count(),
            'openTasks' => Task::whereIn('assigned_to', $members)->whereIn('status', ['pending', 'in_progress'])->count(),
            'pendingExpenses' => Expense::whereIn('user_id', $members)->where('status', 'pending')->count(),
            'pendingLeaves' => LeaveRequest::whereIn('user_id', $members)->where('status', 'pending')->count(),
            'recentAttendance' => Attendance::whereIn('user_id', $members)->with('user')->latest()->take(8)->get(),
        ]);
    }
}
