# punyakesempatan — Buka Jalan

Monorepo Buka Jalan (Blueprint v1.1, `docs/architecture/BLUEPRINT_BUKA_JALAN_V1.1.md`).
Punya Kesempatan Sama = gagasan payung; **Buka Jalan = satu-satunya produk**.

Status: **E01 Foundation, E02 Portal publik, E03 Identity, E04 Registrasi, E05 Digital Passport, E06 Action & progress** (login dapat dikonfigurasi: `BJ_LOGIN_METHOD=email_link|password`). Ini masih rancangan TARGET dan belum punya fitur produksi. Label demo tetap tampil sampai program resmi dikonfirmasi.

| Path | Isi |
|---|---|
| `apps/backend` | Laravel 13 API (modular monolith, `app/Modules/*`) + admin Inertia (E07) |
| `apps/web` | Next.js 16 — portal publik, Digital Passport, BFF |
| `packages/design-tokens` | Token CSS P1 (`@bukajalan/design-tokens`) |
| `docs/adr` | ADR-001…014 · `docs/TBD.md` keputusan terbuka §20 |

## Menjalankan lokal (Laragon / MySQL 8)

```bash
# backend
cd apps/backend
cp .env.example .env && php artisan key:generate
mysql -uroot -e "CREATE DATABASE bukajalan; CREATE DATABASE bukajalan_test;"
php artisan migrate --seed
vendor/bin/pest            # test memakai MySQL bukajalan_test (bukan SQLite)
php artisan serve          # http://127.0.0.1:8000
php artisan schedule:work  # kirim email outbox tiap menit (atau: php artisan outbox:dispatch)
# Email dev (MAIL_MAILER=log) → storage/logs/mail-dev.log — salin tautan login dari sana.
php artisan demo:registration 00 open --capacity=2   # UAT: buka pendaftaran demo (bukan production)

# Admin Center (Inertia) — http://127.0.0.1:8000/admin
pnpm --filter backend-admin build      # atau: pnpm --filter backend-admin dev
php artisan staff:invite admin@example.test "Nama Admin" super_admin global   # lalu outbox:dispatch → tautan di mail-dev.log

# web (dari root repo)
pnpm install
cp apps/web/.env.example apps/web/.env.local   # isi BFF_SERVICE_SECRET = nilai yang sama dengan backend .env
pnpm web:dev               # http://localhost:3000
```

## Pemeriksaan sebelum PR
```bash
pnpm web:lint && pnpm web:typecheck && pnpm web:build
(cd apps/backend && vendor/bin/pint --test && vendor/bin/pest)
pnpm --filter web test   # Vitest (BFF)
pnpm guardrails            # tidak boleh ada ERROR
```

## E2E & aksesibilitas (Playwright, E08-b)
Journey Definition of Done §21 (publik → registrasi terverifikasi → paspor → Connect oleh fasilitator →
rencana → self-report → review → laporan agregat) dan AC14 (axe WCAG 2.1 AA di 360px/tablet/desktop,
keyboard, reduced motion). Berjalan di lokal/staging dengan akun fiktif `@example.test`.
```bash
pnpm --filter e2e install-browsers   # sekali: unduh Chromium
pnpm web:build                       # portal diuji dalam mode produksi (CSP di-enforce)
pnpm e2e                             # menyalakan php artisan serve + next start bila belum jalan
# Catatan: bila `pnpm web:dev` sedang jalan di :3000, E2E memakai dev server itu (CSP hanya Report-Only).
# Hentikan dev server agar E2E menguji build produksi dengan CSP di-enforce.
pnpm e2e:a11y                        # hanya aksesibilitas
```
`globalSetup` menjalankan `php artisan e2e:prepare` (ditolak di luar local/testing): membuka pendaftaran
program demo 00 dan membuat staf uji `e2e.*@example.test` ber-MFA. Email dibaca dari `storage/logs/mail-dev.log`.

