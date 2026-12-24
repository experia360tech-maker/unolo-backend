<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string', 'device_name' => 'nullable|string|max:100']);
        // Serialize token creation with password changes so old credentials cannot issue a token after revocation.
        return DB::transaction(function () use ($request, $data) {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            $request->attributes->set('login_account', $user);
            if (! $user?->hasCompanyAccess() || ! Hash::check($data['password'], $user->password)) {
                throw ValidationException::withMessages(['email' => ['The supplied credentials are invalid.']]);
            }

            return response()->json(['token' => $user->createToken($data['device_name'] ?? 'api')->plainTextToken, 'user' => $user]);
        });
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string|max:72',
            'password' => 'required|string|min:8|max:72|confirmed|different:current_password',
            'password_confirmation' => 'required|string',
            'id' => 'prohibited',
            'user_id' => 'prohibited',
            'company_id' => 'prohibited',
        ]);
        foreach (['current_password', 'password'] as $field) {
            if (strlen($data[$field]) > 72 || str_contains($data[$field], "\0")) {
                throw ValidationException::withMessages([$field => 'Use at most 72 bytes and no null characters.']);
            }
        }

        DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasCompanyAccess(), 403);
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            $user->password = Hash::make($data['password']);
            $user->save();
            $user->tokens()->delete();
        });

        return response()->json(['message' => 'Password changed successfully. Please sign in again.']);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->load('employee'));
    }
}
