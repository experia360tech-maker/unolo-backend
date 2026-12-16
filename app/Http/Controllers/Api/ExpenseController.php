<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\Expense; use Illuminate\Http\Request;
class ExpenseController extends Controller {
 public function index(Request $r){ return Expense::where('user_id',$r->user()->id)->latest()->paginate(20); }
 public function show(Request $r,Expense $expense){ abort_unless($expense->user_id===$r->user()->id || $r->user()->role==='admin',403); return $expense; }
 public function store(Request $r){ $d=$r->validate(['category'=>'required|string|max:80','amount'=>'required|numeric|min:0.01','expense_date'=>'required|date','description'=>'nullable|string','receipt'=>'nullable|image|max:5120']); if($r->hasFile('receipt')) $d['receipt_path']=$r->file('receipt')->store('receipts','public'); unset($d['receipt']); return response()->json(Expense::create($d+['user_id'=>$r->user()->id]),201); }
}