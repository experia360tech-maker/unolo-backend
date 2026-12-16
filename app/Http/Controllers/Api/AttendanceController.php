<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use Illuminate\Http\Request;
class AttendanceController extends Controller {
 public function checkIn(Request $r){
  $d=$r->validate(['latitude'=>'nullable|numeric|between:-90,90','longitude'=>'nullable|numeric|between:-180,180','note'=>'nullable|string|max:1000']);
  $open=Attendance::where('user_id',$r->user()->id)->whereNull('check_out_at')->first();
  if($open) return response()->json(['message'=>'Already checked in','attendance'=>$open],409);
  $a=Attendance::create(['user_id'=>$r->user()->id,'check_in_at'=>now(),'check_in_lat'=>$d['latitude']??null,'check_in_lng'=>$d['longitude']??null,'check_in_note'=>$d['note']??null]);
  return response()->json(['attendance'=>$a],201);
 }
 public function checkOut(Request $r){
  $d=$r->validate(['latitude'=>'nullable|numeric|between:-90,90','longitude'=>'nullable|numeric|between:-180,180','note'=>'nullable|string|max:1000']);
  $a=Attendance::where('user_id',$r->user()->id)->whereNull('check_out_at')->latest('check_in_at')->first();
  if(!$a) return response()->json(['message'=>'No open attendance session'],422);
  $a->update(['check_out_at'=>now(),'check_out_lat'=>$d['latitude']??null,'check_out_lng'=>$d['longitude']??null,'check_out_note'=>$d['note']??null]);
  return response()->json(['attendance'=>$a]);
 }
 public function index(Request $r){ return Attendance::where('user_id',$r->user()->id)->latest()->paginate(20); }
}