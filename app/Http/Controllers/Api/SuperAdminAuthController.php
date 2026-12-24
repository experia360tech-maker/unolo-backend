<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SuperAdminAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:256'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $admin = SuperAdmin::where('email', Str::lower($data['email']))->first();
        $request->attributes->set('platform_actor', $admin?->id);
        if (! $admin?->is_active || strlen($data['password']) > 72 || ! Hash::check($data['password'], $admin->password)) {
            Log::warning('Super admin login failed', ['super_admin_id' => $admin?->id]);
            throw ValidationException::withMessages(['email' => ['The supplied credentials are invalid.']]);
        }

        $expires = now()->addHours(8);
        $token = $admin->createToken($data['device_name'] ?? 'platform', ['platform'], $expires);
        Log::info('Super admin login', ['super_admin_id' => $admin->id]);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $expires,
            'user' => $this->identity($admin),
        ])->header('Cache-Control', 'no-store');
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string|max:72',
            'password' => 'required|string|min:12|max:72|confirmed',
            'email' => 'prohibited',
            'id' => 'prohibited',
        ]);
        $request->user()->replacePassword($data['password'], $data['current_password']);

        return response()->json(['message' => 'Password changed. Sign in again.']);
    }

    public function me(Request $request)
    {
        return response()->json($this->identity($request->user()));
    }

    public function logout(Request $request)
    {
        $admin = $request->user();
        $admin->currentAccessToken()->delete();
        Log::info('Super admin logout', ['super_admin_id' => $admin->id]);

        return response()->json(['message' => 'Logged out']);
    }

    private function identity(SuperAdmin $admin): array
    {
        return $admin->only('id', 'name', 'email', 'is_active') + ['role' => 'super_admin'];
    }
}
