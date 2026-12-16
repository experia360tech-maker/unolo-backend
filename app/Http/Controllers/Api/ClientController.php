<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\Client; use Illuminate\Http\Request;
class ClientController extends Controller {
 public function index(Request $r){ return Client::where('created_by',$r->user()->id)->latest()->paginate(20); }
 public function show(Request $r,Client $client){ abort_unless($client->created_by===$r->user()->id || $r->user()->role==='admin',403); return $client; }
 public function store(Request $r){ $d=$r->validate(['name'=>'required|string|max:180','company'=>'nullable|string|max:180','phone'=>'nullable|string|max:30','email'=>'nullable|email','address'=>'nullable|string','latitude'=>'nullable|numeric|between:-90,90','longitude'=>'nullable|numeric|between:-180,180','notes'=>'nullable|string']); return response()->json(Client::create($d+['created_by'=>$r->user()->id]),201); }
 public function update(Request $r,Client $client){ abort_unless($client->created_by===$r->user()->id || $r->user()->role==='admin',403); $d=$r->validate(['name'=>'sometimes|required|string|max:180','company'=>'nullable|string|max:180','phone'=>'nullable|string|max:30','email'=>'nullable|email','address'=>'nullable|string','latitude'=>'nullable|numeric','longitude'=>'nullable|numeric','notes'=>'nullable|string']); $client->update($d); return $client; }
}