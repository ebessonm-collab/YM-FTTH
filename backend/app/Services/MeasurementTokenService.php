<?php

namespace App\Services;

use App\Models\TestSession;
use Illuminate\Support\Str;
use RuntimeException;

class MeasurementTokenService
{
    public const PREFIX = 'mct1';

    public const VERSION = 1;

    /**
     * @return array{token: string, hash: string, jti: string, expires_at: \Illuminate\Support\Carbon, claims: array<string, mixed>}
     */
    public function issue(TestSession $session): array
    {
        $secret = $this->secret();
        $ttlMinutes = max(1, (int) config('moov.measurement_token_ttl_minutes', 15));
        $issuedAt = now();
        $expiresAt = $issuedAt->copy()->addMinutes($ttlMinutes);
        $jti = (string) Str::uuid();

        $claims = [
            'v' => self::VERSION,
            'sid' => $session->id,
            'uid' => $session->user_id,
            'srv' => $session->test_server_id,
            'scp' => ['config', 'ping', 'download', 'upload'],
            'iat' => $issuedAt->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
            'jti' => $jti,
            'mdb' => (int) config('moov.measurement_download_max_bytes', 26214400),
            'mub' => (int) config('moov.measurement_upload_max_bytes', 10485760),
            'mds' => (int) config('moov.measurement_transfer_max_seconds', 20),
        ];

        $payload = json_encode($claims, JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            throw new RuntimeException('Impossible d\'encoder le jeton de mesure.');
        }

        $payloadB64 = $this->base64UrlEncode($payload);
        $signingInput = self::PREFIX.'.'.$payloadB64;
        $signature = $this->base64UrlEncode(hash_hmac('sha256', $signingInput, $secret, true));
        $token = $signingInput.'.'.$signature;

        return [
            'token' => $token,
            'hash' => hash('sha256', $token),
            'jti' => $jti,
            'expires_at' => $expiresAt,
            'claims' => $claims,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function parse(string $token): array
    {
        $secret = $this->secret();
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX || $parts[1] === '' || $parts[2] === '') {
            throw new RuntimeException('jeton_mal_forme');
        }

        $signingInput = $parts[0].'.'.$parts[1];
        $expected = hash_hmac('sha256', $signingInput, $secret, true);
        $given = $this->base64UrlDecode($parts[2]);
        if ($given === null || ! hash_equals($expected, $given)) {
            throw new RuntimeException('signature_invalide');
        }

        $payload = $this->base64UrlDecode($parts[1]);
        if ($payload === null) {
            throw new RuntimeException('jeton_mal_forme');
        }

        $claims = json_decode($payload, true);
        if (! is_array($claims) || (int) ($claims['v'] ?? 0) !== self::VERSION) {
            throw new RuntimeException('jeton_mal_forme');
        }

        $now = now()->getTimestamp();
        if ((int) ($claims['iat'] ?? 0) > $now + 30) {
            throw new RuntimeException('jeton_pas_encore_valide');
        }
        if ((int) ($claims['exp'] ?? 0) < $now - 30) {
            throw new RuntimeException('jeton_expire');
        }

        return $claims;
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function secret(): string
    {
        $secret = (string) config('moov.measurement_token_secret', '');
        if ($secret === '') {
            throw new RuntimeException('MEASUREMENT_TOKEN_SECRET absent.');
        }

        return $secret;
    }

    private function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $raw): ?string
    {
        $remainder = strlen($raw) % 4;
        if ($remainder > 0) {
            $raw .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($raw, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
