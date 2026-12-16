<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
class AuthController extends Controller {
 public function login(Request $request) {
  $data=$request->validate(['email'=>'required|email','password'=>'required|string','device_name'=>'nullable|string|max:100']);
  if (!Auth::attempt(['email'=>$data['email'],'password'=>$data['password'],'is_active'=>true])) throw ValidationException::withMessages(['email'=>['The supplied credentials are invalid.']]);
  $user=$request->user() ?? \App\Models\User::where('email',$data['email'])->firstOrFail();
  return response()->json(['token'=>$user->createToken($data['device_name'] ?? 'api')->plainTextToken,'user'=>$user]);
 }
 public function logout(Request $request){ $request->user()->currentAccessToken()?->delete(); return response()->json(['message'=>'Logged out']); }
 public function me(Request $request){ return response()->json($request->user()->load('employee')); }
}