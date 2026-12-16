<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\LocationPing;
use Illuminate\Http\Request;
class LocationController extends Controller {
 public function store(Request $r){
  $d=$r->validate(['latitude'=>'required|numeric|between:-90,90','longitude'=>'required|numeric|between:-180,180','accuracy_m'=>'nullable|numeric|min:0','recorded_at'=>'nullable|date']);
  $p=LocationPing::create($d+['user_id'=>$r->user()->id,'recorded_at'=>$d['recorded_at']??now()]);
  return response()->json(['location'=>$p],201);
 }
 public function latest(Request $r){ return LocationPing::where('user_id',$r->user()->id)->latest('recorded_at')->first(); }
}