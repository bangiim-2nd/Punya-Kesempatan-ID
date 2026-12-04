<?php

/**
 * Konfigurasi domain Buka Jalan.
 * Nilai yang masih TBD di Blueprint v1.1 §20 sengaja dibuat bisa dikonfigurasi;
 * asumsi default dicatat di docs/adr/.
 */
return [

    /*
     * Mekanisme login peserta — TBD (ADR-003).
     * 'email_link' (default usulan) | 'password'. Driver mengimplementasikan
     * App\Modules\Identity\Contracts\LoginMethod; nilai lain ditolak saat boot.
     */
    'login_method' => env('BJ_LOGIN_METHOD', 'email_link'),

    /* URL portal Next.js — dipakai untuk tautan di email (verifikasi, login, atur sandi). */
    'portal_url' => env('BJ_PORTAL_URL', 'http://localhost:3000'),

    /* Timestamp disimpan UTC; tampilan & perhitungan follow-up D+7/30/90 memakai zona ini. */
    'display_timezone' => env('BJ_DISPLAY_TIMEZONE', 'Asia/Jakarta'),

    'email_verification' => [
        'ttl_minutes' => 30,          // §16
        'resend_per_hour' => 3,
    ],

    'session' => [
        'ttl_hours' => (int) env('BJ_SESSION_TTL_HOURS', 168), // sesi peserta absolut (7 hari)
        'touch_minutes' => 5,
    ],

    'password' => [
        'min_length' => 10,
    ],

    /* Versi pemberitahuan privasi yang berlaku — consent mencatat versi ini (§16). */
    'privacy_notice_version' => env('BJ_PRIVACY_NOTICE_VERSION', 'draft-0.1'),

    'outbox' => [
        'max_attempts' => 5,
    ],

    'idempotency' => [
        'ttl_hours' => 24,
    ],

    'follow_up' => [
        'checkpoint_days' => [7, 30, 90],
    ],

    /* Secret BFF → backend. Wajib ≥32 karakter di staging/production (fail-fast). */
    'bff_service_secret' => env('BFF_SERVICE_SECRET'),
];
