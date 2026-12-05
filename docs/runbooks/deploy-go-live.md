# Runbook: Deploy & Go-live

Untuk: engineer yang men-deploy Buka Jalan ke staging/production. Komponen:
- **portal** Next.js (`apps/web`): BFF, cookie `__Host-bj_sid`;
- **backend** Laravel (`apps/backend`): API internal + Admin Center `/admin`;
- **MySQL 8**.

Aturan: rilis hanya setelah P0 kritis dan gate keamanan lulus (§19). Jika belum siap, pakai prototipe berlabel demo, bukan pendaftaran palsu.

## 1. Konfigurasi wajib
Backend akan **menolak boot** (fail-fast) bila konfigurasi berikut tidak terpenuhi di staging/production:

| Variabel | Nilai |
|---|---|
| `APP_ENV` | `staging` / `production` |
| `APP_DEBUG` | `false` |
| `LOG_LEVEL` | bukan `debug` |
| `APP_URL` | `https://admin.<domain>` (dipakai di link undangan staf) |
| `SESSION_DRIVER` | `database` |
| `SESSION_SECURE_COOKIE` / `SESSION_ENCRYPT` | `true` / `true` |
| `MAIL_MAILER` | SMTP/penyedia nyata (bukan `log`/`array`) |
| `BFF_SERVICE_SECRET` | ≥32 karakter acak, **sama** di portal & backend |
| `BJ_PORTAL_URL` | `https://<domain portal>` |
| `BJ_BACKUP_KEY` | dari `php artisan backup:key` (lihat `backup-restore.md`) |
| `BJ_PRIVACY_LEDGER_PATH` | lokasi ledger privasi (disinkronkan off-host terpisah dari backup DB) |

Portal (`apps/web`):
- `BACKEND_INTERNAL_URL`: jaringan internal, **jangan** diekspos publik;
- `BFF_SERVICE_SECRET`;
- `NEXT_PUBLIC_SITE_URL`.

Lainnya:
- `BJ_LOGIN_METHOD` (`email_link` | `password`, ADR-010).
- `BJ_HSTS=false` sampai langkah 4.
- **Jangan** jalankan `e2e:prepare` atau `demo:registration`; keduanya ditolak di production.

## 2. Urutan deploy
1. `php artisan down --render="errors::503"` (bila sudah live)
2. Backup sebelum migrasi: `php artisan backup:run`
3. Backend: `composer install --no-dev --optimize-autoloader` → `php artisan migrate --force` → `php artisan config:cache route:cache view:cache`
4. Admin assets: `pnpm --filter backend-admin build`
5. Portal: `pnpm --filter web build` → restart proses `next start` (di belakang reverse proxy TLS)
6. Scheduler: cron `* * * * * php artisan schedule:run`. Tidak ada queue worker yang wajib (listener sinkron; email lewat outbox terjadwal).
7. `php artisan up`
8. Smoke test:
   - halaman publik tampil, dengan label demo bila program belum resmi;
   - login staf + MFA berhasil;
   - `php artisan backup:verify` mengeluarkan OK.

## 3. Gate sebelum go-live (centang semua)
- [ ] CI hijau: guardrail, Pint/Pest, audit Composer/pnpm, lint/typecheck/Vitest, build.
- [ ] E2E **lokal** hijau: `pnpm e2e` (journey DoD §21 + AC14). `e2e:prepare` sengaja ditolak di staging. Di staging cukup smoke test manual dengan akun fiktif yang dibuat lewat alur normal. **Jangan** mengubah `APP_ENV` staging menjadi `local`.
- [ ] **Pengendali data resmi** dinyatakan di `/privasi`. Halaman kini menampilkan penyelenggara (Bidang TIL PKS). Notice wajib menyebut pengendali data, penerima (termasuk penyedia email), retensi, dan bahwa data layanan tidak masuk basis keanggotaan, CRM kampanye, atau audience iklan (ADR-008).
- [ ] Review `bj-qa` dan `bj-privacy-guard` terbaru sudah ditindaklanjuti.
- [ ] `backup:verify` OK di server target; durasi dicatat (RTO).
- [ ] Load test 100 VU di staging sudah diukur (lihat `load-test.md`); hasil dicatat apa adanya.
- [ ] Super admin pertama diundang lewat `php artisan staff:invite <email> "<nama>" super_admin global`, sudah login, dan MFA aktif. Minimal dua super admin.
- [ ] Notice privasi final menggantikan `draft-0.1` (`BJ_PRIVACY_NOTICE_VERSION`), dan retensi diputuskan (docs/TBD.md).
- [ ] Semua TBD §20 yang memblokir sudah terjawab, **sebelum** label demo dihapus: identitas penyelenggara, program resmi, kebijakan usia, definisi VOP, dan lain-lain.

## 4. Setelah domain & TLS final stabil
1. Pastikan sertifikat valid dan semua subdomain melayani HTTPS.
2. Set `BJ_HSTS=true` di portal **dan** backend → rebuild/restart. Ini juga mengaktifkan `upgrade-insecure-requests`.
3. Verifikasi: `curl -sI https://<domain>/ | grep -i strict-transport` → `max-age=31536000; includeSubDomains`.
4. Jangan menambahkan `preload` tanpa keputusan tertulis, karena sulit dibatalkan.

## 5. Rollback
- **Kode:** deploy ulang rilis sebelumnya.
- **Migrasi yang aman dibalik:** `php artisan migrate:rollback --step=1`.
- **Data rusak:** ikuti `backup-restore.md` §4.
