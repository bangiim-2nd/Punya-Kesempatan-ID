<?php

/**
 * Konfigurasi domain Buka Jalan.
 * Nilai yang masih TBD di Blueprint v1.1 §20 sengaja dibuat bisa dikonfigurasi;
 * asumsi default dicatat di docs/adr/.
 */
return [

    /*
     * Mekanisme login peserta — TBD (ADR-003).
     * 'email_link' (default usulan) | 'password'. Implementasi di E03 lewat
     * interface App\Modules\Identity\Contracts\LoginMethod.
     */
    'login_method' => env('BJ_LOGIN_METHOD', 'email_link'),

    /* Timestamp disimpan UTC; tampilan & perhitungan follow-up D+7/30/90 memakai zona ini. */
    'display_timezone' => env('BJ_DISPLAY_TIMEZONE', 'Asia/Jakarta'),

    'email_verification' => [
        'ttl_minutes' => 30,          // §16
        'resend_per_hour' => 3,
    ],

    'idempotency' => [
        'ttl_hours' => 24,
    ],

    'follow_up' => [
        'checkpoint_days' => [7, 30, 90],
    ],

    /* Secret BFF → backend (E03). Wajib terisi di staging/production. */
    'bff_service_secret' => env('BFF_SERVICE_SECRET'),
];
