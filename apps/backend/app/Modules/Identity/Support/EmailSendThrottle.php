<?php

namespace App\Modules\Identity\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Pembatas pengiriman tautan email (login / atur sandi). Diam-diam: pemanggil tetap
 * membalas 202 generik walau dibatasi, agar tidak membocorkan akun.
 *
 * Dua lapis (review QA E03 P3):
 * - per (email + IP klien): 3/jam — penyerang dari satu IP tidak bisa menghabiskan
 *   kuota pemilik akun yang meminta dari IP lain;
 * - per email global: 10/jam — rem terhadap banjir dari banyak IP.
 */
final class EmailSendThrottle
{
    public const PER_CLIENT = 3;

    public const PER_EMAIL = 10;

    public static function allow(string $kind, string $normalizedEmail, string $clientIp): bool
    {
        $email = hash('sha256', $normalizedEmail);
        $client = "{$kind}:client:".hash('sha256', $email.'|'.$clientIp);
        $global = "{$kind}:email:{$email}";

        if (RateLimiter::tooManyAttempts($client, (int) config('bukajalan.email_verification.resend_per_hour', self::PER_CLIENT))
            || RateLimiter::tooManyAttempts($global, self::PER_EMAIL)) {
            return false;
        }

        RateLimiter::hit($client, 3600);
        RateLimiter::hit($global, 3600);

        return true;
    }
}
