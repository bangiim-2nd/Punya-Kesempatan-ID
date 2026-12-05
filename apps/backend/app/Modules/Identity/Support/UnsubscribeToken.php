<?php

namespace App\Modules\Identity\Support;

/**
 * Token berhenti menerima pengingat tindak lanjut (§8.4 "opt-out menghentikan reminder", AC11,
 * RFC 8058 one-click). Format: `<consent_id>.<hmac-sha256>` — terikat ke consent follow_up
 * yang AKTIF saat email dikirim (review privacy E08 m5): setelah peserta opt-in ulang, token di
 * email lama tidak berlaku lagi; id akun tidak muncul di email. Kunci diturunkan dari APP_KEY
 * dengan label tujuan, sehingga token HANYA bisa menarik consent follow_up.
 */
final class UnsubscribeToken
{
    private const PURPOSE = 'unsubscribe:follow_up:v2';

    public static function make(string $consentId): string
    {
        return $consentId.'.'.self::sign($consentId);
    }

    /** @return string|null consent_id bila tanda tangan sah */
    public static function verify(string $token): ?string
    {
        if (! preg_match('/^([0-9a-z]{26})\.([0-9a-f]{64})$/', $token, $m)) {
            return null;
        }

        return hash_equals(self::sign($m[1]), $m[2]) ? $m[1] : null;
    }

    private static function sign(string $userId): string
    {
        $key = hash_hmac('sha256', self::PURPOSE, (string) config('app.key'), true);

        return hash_hmac('sha256', $userId, $key);
    }
}
