<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\Visit; use Illuminate\Http\Request;
class VisitController extends Controller {
 public function index(Request $r){ return Visit::with('client')->where('user_id',$r->user()->id)->latest()->paginate(20); }
 public function show(Request $r,Visit $visit){ abort_unless($visit->user_id===$r->user()->id || $r->user()->role==='admin',403); return $visit->load('client'); }
 public function store(Request $r){ $d=$r->validate(['client_id'=>'required|exists:clients,id','latitude'=>'nullable|numeric','longitude'=>'nullable|numeric','notes'=>'nullable|string','outcome'=>'nullable|string']); return response()->json(Visit::create($d+['user_id'=>$r->user()->id,'check_in_at'=>now()]),201); }
}