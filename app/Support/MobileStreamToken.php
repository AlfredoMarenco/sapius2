<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;

class MobileStreamToken
{
    /**
     * Issue an encrypted short-lived token for mobile media/PDF streaming.
     *
     * @return array{stream_token: string, expires_at: string}
     */
    public static function issue(int $userId, string $currentApiToken, string $mac, int $ttlSeconds = 14400): array
    {
        $exp = time() + $ttlSeconds;
        $payload = [
            'uid' => $userId,
            'th' => hash('sha256', $currentApiToken),
            'mac' => strtolower(trim($mac)),
            'exp' => $exp,
        ];

        return [
            'stream_token' => Crypt::encryptString((string) json_encode($payload)),
            'expires_at' => Carbon::createFromTimestamp($exp)->toIso8601String(),
        ];
    }

    /**
     * Verify and decode a mobile stream token.
     *
     * @return array{uid: int, th: string, mac: string, exp: int}|null
     */
    public static function verify(string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        try {
            $decrypted = Crypt::decryptString($token);
            $decoded = json_decode($decrypted, true);

            if (! is_array($decoded)) {
                return null;
            }

            $uid = (int) ($decoded['uid'] ?? 0);
            $th = (string) ($decoded['th'] ?? '');
            $mac = strtolower(trim((string) ($decoded['mac'] ?? '')));
            $exp = (int) ($decoded['exp'] ?? 0);

            if ($uid <= 0 || $th === '' || $exp < time()) {
                return null;
            }

            return [
                'uid' => $uid,
                'th' => $th,
                'mac' => $mac,
                'exp' => $exp,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
