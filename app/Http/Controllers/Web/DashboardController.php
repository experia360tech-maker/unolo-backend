<?php
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller; use App\Models\{User,Attendance,Task,Expense,LeaveRequest};
class DashboardController extends Controller {
 public function __invoke(){ return view('dashboard',[
 'employees'=>User::where('role','employee')->count(),
 'present'=>Attendance::whereDate('check_in_at',today())->count(),
 'openTasks'=>Task::whereIn('status',['pending','in_progress'])->count(),
 'pendingExpenses'=>Expense::where('status','pending')->count(),
 'pendingLeaves'=>LeaveRequest::where('status','pending')->count(),
 'recentAttendance'=>Attendance::with('user')->latest()->take(8)->get()
 ]); }
}