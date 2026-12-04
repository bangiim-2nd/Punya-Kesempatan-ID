# ADR-009: Keputusan teknis fondasi (E01)

- Status: Proposed
- Tanggal: 2026-12-04
- Sumber: Blueprint Buka Jalan v1.1 §5, §10, §17, §18; epic E01

## Keputusan
1. **Versi terkunci awal:** Laravel 13.45 / PHP ≥ 8.4, MySQL 8 (lokal 8.4), Next.js 16.5 / React 19.3 / Tailwind 4, Pest 4, pnpm 10 (workspace `apps/web` + `packages/*`).
2. **ID = ULID** (`CHAR(26)`) di semua tabel domain, termasuk `users`; `sessions.user_id` ikut `CHAR(26)`.
3. **Seed referensi** (`products: buka-jalan`, `mission_definitions: explore/connect/start`) dibuat oleh `BukaJalanSeeder` dengan `Str::ulid()` dan dicari lewat kunci natural (slug/code). ID literal di `docs/architecture/schema-reference.sql` (mis. `01JBUKAJALAN…`) **bukan ULID valid** (mengandung I/L/O/U) sehingga akan ditolak `HasUlids` saat route binding — jangan pakai ID literal itu di kode.
4. **Test DB = MySQL** (`bukajalan_test`), bukan SQLite, karena AC04 bergantung pada row lock InnoDB.
5. **Collation** `utf8mb4_0900_ai_ci` (sesuai skema referensi) lewat `DB_COLLATION`.
6. **`App\Models\User` tetap di `app/Models`** untuk kompatibilitas auth provider Laravel; logika Identity (verifikasi, consent, RBAC) berada di `app/Modules/Identity`.
7. **Next.js `cacheComponents: true`**: route segment config `dynamic = "force-dynamic"` tidak dipakai. `Cache-Control: no-store` + `X-Robots-Tag: noindex` untuk rute pribadi (`/buka-jalan/paspor/**`, `/buka-jalan/00/konfirmasi`, `/verifikasi-email`, `/api/bff/**`) dipasang di `next.config.ts`; halaman paspor tetap wajib `metadata.robots = { index: false }`.
8. **Token desain** bersumber tunggal di `packages/design-tokens/tokens.css` dan dipetakan ke tema Tailwind di `apps/web/src/app/globals.css`.
9. **Nilai TBD** (§20) dibaca dari `config/bukajalan.php` / env, bukan konstanta kode.

## Konsekuensi
- `follow_ups.checkpoint_days` dijaga CHECK constraint MySQL (7/30/90); test menolak nilai lain.
- Perubahan versi dependensi mayor memerlukan ADR baru + uji kompatibilitas (§5).

## Pertanyaan terbuka
- Hosting (§17, §20): Node runtime, worker queue permanen, dan cron harus didukung sebelum memilih shared hosting vs VPS.

## Addendum 2026-12-05: hasil review QA & privacy E01
1. **Sesi DB = UTC** (`DB_TIMEZONE=+00:00`), sehingga `NOW()`/`CURRENT_TIMESTAMP` konsisten antara lokal (WIB) dan CI.
2. **Constraint DB sebagai pagar kedua** (migration `harden_domain_constraints`):
   - satu action plan aktif per paspor (generated column `active_marker` + unique);
   - `verifications.verified_at` presisi mikrodetik; query VOP memakai tie-breaker ULID `id`;
   - stempel bersumber `attendance` wajib punya `verified_by`;
   - `role_assignments`: `scope_id` wajib untuk program/lab dan kosong untuk global; unique memakai `scope_key = COALESCE(scope_id,'*')`.
3. **Matriks role × scope (asumsi turunan §9, perlu konfirmasi pemilik produk):** facilitator→lab; follow_up_officer→program|lab; program_manager→program; content_editor→global|program; super_admin→global; research_viewer→global|program.
4. **Append-only `verifications`** ditegakkan di model pada E06, bukan dengan trigger, karena trigger butuh SUPER saat binlog aktif dan umumnya tidak tersedia di shared hosting.
5. **Fail-fast deployment:** staging/production menolak boot bila APP_DEBUG, LOG_LEVEL=debug, mailer log, cookie tidak Secure, session tidak terenkripsi, atau BFF secret lemah. Default `session.secure` aman di luar local, `session.encrypt` default true.
6. **CSP** dipasang sebagai `Report-Only` sampai nonce diterapkan (E05); wajib dinaikkan ke enforce sebelum go-live. HSTS menunggu domain final.
7. Route `welcome` Laravel dihapus.

## Ditunda ke epic terkait (dari review)
- E03: redaksi log (Monolog processor untuk email/token, `QueryException` tanpa binding), job hanya membawa ID (token dibuat di dalam job), `actor_ref` idempotency = ULID/HMAC, atestasi usia ≥18 (TBD), consent append-only kecuali `withdrawn_at`, `Model::shouldBeStrict()`, `x-nextjs-stale-time` saat logout.
- E04: test AC04 konkuren dengan proses terpisah + `DatabaseTruncation`; `lockForUpdate()` juga pada hitungan slot.
- E07: allowlist key `audit_logs.safe_metadata`, indeks operasional (outbox, audit, idempotency), panduan redaksi free text.
- E08: retensi & anonimisasi (`users.anonymized_at`), gitleaks + `composer audit`/`pnpm audit` di CI.
