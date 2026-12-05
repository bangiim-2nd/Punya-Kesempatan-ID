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

    /*
     * Registrasi (E04) — kebijakan TBD §20, default paling aman (ADR-011).
     */
    'registration' => [
        // 'adults_only': wajib atestasi ≥18 tahun; data peserta <18 TIDAK diterima
        // sampai kebijakan usia & persetujuan wali diputuskan (§16, AC16).
        'age_policy' => env('BJ_AGE_POLICY', 'adults_only'),
        // Pendaftaran pending yang tidak diverifikasi → expired (tidak memesan kuota).
        'pending_ttl_hours' => (int) env('BJ_REG_PENDING_TTL_HOURS', 72),
        // Peserta boleh membatalkan sendiri sampai N menit sebelum program dimulai.
        'cancel_cutoff_minutes' => (int) env('BJ_REG_CANCEL_CUTOFF_MINUTES', 0),
        // Pembatalan peserta terkonfirmasi mempromosikan waitlist tertua (FIFO).
        'auto_promote_waitlist' => (bool) env('BJ_REG_AUTO_PROMOTE', true),
        // Dorongan ke server per IP klien per menit.
        'submit_per_minute' => 5,
    ],

    'outbox' => [
        'max_attempts' => 5,
    ],

    'idempotency' => [
        'ttl_hours' => 24,
    ],

    'follow_up' => [
        'checkpoint_days' => [7, 30, 90],
    ],

    /*
     * Backup terenkripsi (§16, ADR-018): harian, RPO 24 jam / RTO 4 jam; uji restore berkala.
     * Kunci terpisah dari APP_KEY — simpan salinannya di luar server (runbook).
     */
    'backup' => [
        'key' => env('BJ_BACKUP_KEY'),
        'path' => env('BJ_BACKUP_PATH') ?: storage_path('app/private/backups'),
        'keep_days' => (int) env('BJ_BACKUP_KEEP_DAYS', 14),
        'mysqldump_path' => env('BJ_MYSQLDUMP_PATH') ?: 'mysqldump',
        'mysql_path' => env('BJ_MYSQL_PATH') ?: 'mysql',
        // Akun MySQL khusus backup/restore (hak CREATE/DROP untuk uji restore); kosong = akun aplikasi.
        'db_username' => env('BJ_BACKUP_DB_USERNAME'),
        'db_password' => env('BJ_BACKUP_DB_PASSWORD'),
    ],

    /* Ledger hak subjek data di luar DB (anonimisasi & penarikan consent) — ADR-019, runbook backup §4. */
    'privacy_ledger_path' => env('BJ_PRIVACY_LEDGER_PATH') ?: storage_path('app/private/privacy-ledger.jsonl'),

    /* HSTS untuk Admin Center (portal: BJ_HSTS di apps/web). Aktifkan setelah domain & TLS final (§16, ADR-017). */
    'hsts' => (bool) env('BJ_HSTS', false),

    /* Admin Center (ADR-014/016). */
    'admin' => [
        // Sesi staf absolut (selain idle SESSION_LIFETIME): login + MFA ulang setelah 8 jam.
        'absolute_session_minutes' => (int) env('BJ_ADMIN_ABSOLUTE_SESSION_MINUTES', 480),
        // Lockout progresif MFA: kegagalan per akun per 24 jam sebelum dikunci (butuh reset super admin).
        'mfa_daily_failure_limit' => 15,
    ],

    /*
     * Laporan KPI/VOP (§15, ADR-015). Ambang publikasi & definisi milestone = TBD;
     * nilai default di bawah adalah asumsi pilot yang dapat diubah tanpa deploy kode.
     */
    'reporting' => [
        // Sel 1..min_cell-1 disembunyikan. Tidak dapat diturunkan di bawah 5 lewat env (review privacy N1).
        'min_cell' => max(5, (int) env('BJ_REPORT_MIN_CELL', 5)),
        'first_step_days' => 7,
        'vop_window_days' => (int) env('BJ_VOP_WINDOW_DAYS', 30),
        // Target ilustratif D2 hlm. 5 — bukan hasil aktual.
        'targets' => [
            'attended' => [50, 75, 100],
            'assessed' => [43, 64, 85],
            'completed' => [35, 53, 70],
            'action_plan' => [30, 45, 60],
            'first_step' => [20, 30, 40],
            'vop' => [13, 19, 25],
        ],
    ],

    /* Secret BFF → backend. Wajib ≥32 karakter di staging/production (fail-fast). */
    'bff_service_secret' => env('BFF_SERVICE_SECRET'),
];
