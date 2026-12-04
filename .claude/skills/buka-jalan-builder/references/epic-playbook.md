# Epic Playbook — E01 s.d. E09

Setiap epic selesai hanya jika: kode + test untuk AC terkait lulus, `check_guardrails.py`
tanpa ERROR, dan TBD yang tersentuh tercatat di `docs/adr/`.

## E01 Foundation — dependensi: keputusan stack
- [ ] `scripts/scaffold_monorepo.sh` → struktur §17, ADR-001..008
- [ ] `apps/backend`: `composer create-project laravel/laravel` (PHP 8.4), MySQL 8, queue `database`
- [ ] `apps/web`: `npx create-next-app@latest --ts --tailwind --app`
- [ ] `packages/design-tokens` dari `assets/design-tokens.css`
- [ ] Migration dari `assets/schema.sql` (semua tabel inti), seed `products(buka-jalan)` + `mission_definitions(explore,connect,start)`
- [ ] CI: lint/typecheck → test → build; test DB = MySQL 8 (bukan SQLite)
- AC: fondasi untuk semua

## E02 Public portal — E01, approval brand
- [ ] Route `/`, `/tentang`, `/buka-jalan` (301 → `/`), `/buka-jalan/00`, `/privasi`, `/bantuan`
- [ ] Komponen: BrandHeader, ProgramHero, EventFacts, LabCard, AgendaTimeline, FAQ, Footer
- [ ] Data dari `GET /programs/{slug}`, `/labs`, `/agenda` (hanya published)
- [ ] Gambar base64 P1 → aset terpisah terkompresi; label demo tetap
- [ ] sitemap/canonical hanya halaman publik
- AC: AC01, AC14

## E03 Identity — E01, privacy policy
- [ ] users (normalized_email unique), token verifikasi hash/30 menit/POST
- [ ] Session BFF (`bj_sid`), admin session terpisah + MFA
- [ ] consents versioned (service, follow_up terpisah)
- [ ] role_assignments + `hasRoleScoped`, deny by default
- [ ] Login: email-link vs password = **TBD (ADR-003)** — buat interface `LoginMethod`
- AC: AC06, AC13 (dasar), AC16

## E04 Registration — E02/E03
- [ ] `POST /programs/{slug}/registrations` → 202 generik, throttle, idempotency
- [ ] State machine §8.2 + `ConfirmRegistration` (lock lab)
- [ ] Waitlist + promosi idempoten saat cancel
- [ ] `/buka-jalan/00/konfirmasi`, `GET /me/registrations/{id}/joining-info`
- [ ] Email via `notification_outbox` dengan retry
- AC: AC02, AC03, AC04, AC05, AC15

## E05 Passport — E04
- [ ] `/buka-jalan/paspor`, `/misi`, `/peluang`, `/saya` (noindex, no-store)
- [ ] PathSelector → `PUT /me/passports/{id}/path` → Explore + path_history
- [ ] Connect dari konfirmasi fasilitator; Start dari plan
- [ ] Opportunity catalog + filter (published, tidak expired, sumber+syarat tampil)
- [ ] ProgressCard 0/33/67/100; tanpa ranking
- AC: AC07, AC09, AC10, AC14

## E06 Action & progress — E05
- [ ] NextStepForm → plan versioned; self-report; review officer scoped
- [ ] `/buka-jalan/paspor/tindak-lanjut`, follow-up D+7/30/90 + opt-out
- AC: AC08, AC11

## E07 Pilot ops — E04/E06
- [ ] Admin Inertia: Overview, Program & Lab, Registrasi, Attendance, Opportunity, Passport & Progress, Follow-up, Issue Log, Reports, Access & Privacy
- [ ] Assessments versioned (sukarela)
- [ ] Metrics endpoint: KPI §15 + VOP dengan cut-off/denominator, small-cell suppression
- [ ] Export terbatas, audit
- AC: AC12, AC13

## E08 Release — E01–E07
- [ ] Playwright DoD journey §21 (akun fiktif di staging)
- [ ] Security: CSP, HSTS, rate limit, headers, dependency audit
- [ ] Aksesibilitas 360px/tablet/desktop, keyboard, kontras, reduced motion
- [ ] Load test 100 VU: p95 baca <500ms, mutasi <1s (ukur, jangan klaim)
- [ ] Backup harian + uji restore (RPO 24j/RTO 4j), runbook
- [ ] Semua TBD §20 terjawab sebelum label demo dihapus
- AC: semua P0, AC15, AC16

## E09 Expansion — evaluasi pilot
- Give One Get One (moderasi + consent dua pihak), referral, regional, Impact. Butuh ADR baru. Jangan mulai sebelum evaluasi pilot.

## Matriks AC → test
| AC | Lapisan test |
|---|---|
| AC01, AC02, AC10 | Feature (Pest) + Playwright |
| AC03, AC04, AC05, AC15 | Feature Pest di MySQL; AC04 konkuren |
| AC06, AC13 | Feature Pest: akses silang → 404/403 |
| AC07, AC08, AC09, AC12 | Unit + Feature Pest |
| AC11 | Unit (tanggal WIB) + Feature (opt-out) |
| AC14 | Playwright viewport + axe |
| AC16 | `check_guardrails.py` + review `bj-privacy-guard` |
