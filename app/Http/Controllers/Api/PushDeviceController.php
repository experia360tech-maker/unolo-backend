<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class PushDeviceController
{
    private function session(Request $r): PersonalAccessToken
    {
        $session = $r->user()->currentAccessToken();
        abort_unless($session instanceof PersonalAccessToken, 403, 'Use a bearer session to register a device.');

        return $session;
    }

    public function register(Request $r)
    {
        $session = $this->session($r);
        $token = $r->validate(['token' => ['required', 'string', 'min:20', 'max:4096', 'regex:/^[!-~]+$/D']])['token'];
        $hash = hash('sha256', $token);
        DB::transaction(function () use ($session, $r, $token, $hash) {
            $session->newQuery()->lockForUpdate()->findOrFail($session->id);
            $device = DB::table('push_devices')->where('personal_access_token_id', $session->id)->first();
            if ($device?->fingerprint === $hash) {
                return;
            }
            // Rotating the device or switching accounts also drops prior pending deliveries.
            DB::table('push_devices')->where('personal_access_token_id', $session->id)->orWhere('fingerprint', $hash)->delete();
            DB::table('push_devices')->insert(['personal_access_token_id' => $session->id, 'user_id' => $r->user()->id, 'fingerprint' => $hash, 'device_token' => Crypt::encryptString($token), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);

        return response()->noContent();
    }

    public function remove(Request $r)
    {
        DB::table('push_devices')->where('personal_access_token_id', $this->session($r)->id)->delete();

        return response()->noContent();
    }
}
