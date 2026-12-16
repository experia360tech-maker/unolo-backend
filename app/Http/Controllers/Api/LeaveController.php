<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\LeaveRequest; use Illuminate\Http\Request;
class LeaveController extends Controller {
 public function index(Request $r){ return LeaveRequest::where('user_id',$r->user()->id)->latest()->paginate(20); }
 public function show(Request $r,LeaveRequest $leave){ abort_unless($leave->user_id===$r->user()->id || $r->user()->role==='admin',403); return $leave; }
 public function store(Request $r){ $d=$r->validate(['leave_type'=>'required|string|max:60','start_date'=>'required|date','end_date'=>'required|date|after_or_equal:start_date','reason'=>'nullable|string']); return response()->json(LeaveRequest::create($d+['user_id'=>$r->user()->id]),201); }
}