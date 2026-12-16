<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebasePush
{
    private const AUTH = 'https://oauth2.googleapis.com/token';

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public function authenticate(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Missing push credentials.');
        }
        $key = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (! isset($key['client_email'],$key['private_key'],$key['project_id'])) {
            throw new RuntimeException('Invalid service account.');
        }
        $header = $this->encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $now = now()->timestamp;
        $claims = $this->encode(json_encode(['iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => self::AUTH, 'iat' => $now, 'exp' => $now + 3600], JSON_THROW_ON_ERROR));
        $payload = $header.'.'.$claims;
        if (! openssl_sign($payload, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing failed.');
        }
        $response = Http::asForm()->withoutRedirecting()->connectTimeout(5)->timeout(10)->post(self::AUTH, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $payload.'.'.$this->encode($signature),
        ]);
        if (! $response->successful() || ! $response->json('access_token')) {
            throw new RuntimeException('Push authorization failed.');
        }

        return ['access' => $response->json('access_token'), 'project' => $key['project_id']];
    }

    public function send(array $auth, string $token, array $message): string
    {
        $url = 'https://fcm.googleapis.com/v1/projects/'.rawurlencode($auth['project']).'/messages:send';
        $response = Http::withToken($auth['access'])->withoutRedirecting()->connectTimeout(5)->timeout(10)->post($url, ['message' => ['token' => $token] + $message]);
        if ($response->successful()) {
            return 'sent';
        }
        foreach ($response->json('error.details', []) as $error) {
            if (($error['errorCode'] ?? null) === 'UNREGISTERED') {
                return 'unregistered';
            }
        }

        return 'retry';
    }
}
