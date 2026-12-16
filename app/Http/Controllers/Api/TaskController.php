<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\Request;
class TaskController extends Controller {
 public function index(Request $r){ return Task::where('assigned_to',$r->user()->id)->latest()->paginate(20); }
 public function show(Request $r, Task $task){ abort_unless($task->assigned_to===$r->user()->id || $r->user()->role==='admin',403); return $task; }
 public function update(Request $r, Task $task){
  abort_unless($task->assigned_to===$r->user()->id || $r->user()->role==='admin',403);
  $d=$r->validate(['status'=>'required|in:pending,in_progress,completed,cancelled']);
  $task->update($d+($d['status']==='completed'?['completed_at'=>now()]:[])); return $task;
 }
}