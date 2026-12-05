<?php

namespace App\Modules\Identity\Support;

/**
 * Token berhenti menerima pengingat tindak lanjut (§8.4 "opt-out menghentikan reminder", AC11,
 * RFC 8058 one-click). Format: `<user_id>.<hmac-sha256>`; kunci diturunkan dari APP_KEY dengan
 * label tujuan, sehingga token HANYA berlaku untuk menarik consent follow_up — tidak memberi
 * akses akun/data. Tidak kedaluwarsa (tautan email lama tetap bisa dipakai berhenti).
 */
final class UnsubscribeToken
{
    private const PURPOSE = 'unsubscribe:follow_up:v1';

    public static function make(string $userId): string
    {
        return $userId.'.'.self::sign($userId);
    }

    /** @return string|null user_id bila tanda tangan sah */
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
