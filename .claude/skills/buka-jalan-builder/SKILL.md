---
name: buka-jalan-builder
description: Bangun, review, atau uji aplikasi Buka Jalan (punyakesempatan.id) sesuai Blueprint v1.1 — Laravel API + Next.js portal/paspor + admin Inertia. Pakai saat mengerjakan epic E01–E09, migration, API v1, stempel paspor, action plan, VOP, RBAC, atau AC01–AC16.
---

# Buka Jalan Builder

Skill ini membuat Claude Code bekerja sebagai tim engineering Buka Jalan yang patuh pada
**Blueprint v1.1** (`references/blueprint-v1.1.md`). Blueprint adalah sumber kebenaran;
jika kode, permintaan, atau asumsi bertentangan dengan blueprint, sebutkan konfliknya
dan minta keputusan — jangan diam-diam memilih.

## Kapan dipakai

- Scaffold repo `punyakesempatan/` atau menambah modul/migration/endpoint/komponen.
- Mengimplementasikan epic E01–E09 (§19).
- Review PR/kode terhadap aturan domain, RBAC, privasi, dan AC01–AC16.
- Menulis test (Pest/PHPUnit, Vitest, Playwright) untuk AC.

## Langkah kerja standar

1. **Orientasi.** Cek apakah repo sudah ada (`apps/backend`, `apps/web`). Jika belum dan
   user minta mulai, jalankan `scripts/scaffold_monorepo.sh <target-dir>`.
2. **Petakan tugas ke blueprint.** Tentukan epic (§19), modul (§7), tabel (§10), endpoint
   (§12), dan AC (§18) yang terkena. Baca bagian blueprint yang relevan — jangan dari ingatan.
3. **Cek keputusan TBD (§20).** Jika tugas bergantung pada TBD (mis. login email-link vs
   password, kapasitas lab, retensi, definisi milestone VOP), tanyakan atau buat
   implementasi yang bisa dikonfigurasi dan catat asumsi di `docs/adr/`.
4. **Implementasi** mengikuti pola di `references/critical-patterns.md` dan skema di
   `assets/schema.sql`, kontrak di `assets/openapi-v1.yaml`, token di `assets/design-tokens.css`.
5. **Test dulu untuk aturan kritis:** kuota atomik (AC04), IDOR (AC06), stempel (AC07),
   verifikasi (AC08), VOP (AC12), scope admin (AC13).
6. **Guardrail check** sebelum selesai: `python3 scripts/check_guardrails.py <repo-dir>`.
   Perbaiki semua temuan `ERROR`; jelaskan `WARN` yang sengaja dibiarkan.
7. **Laporkan** ke user: apa yang dibuat, AC mana yang tercakup test, TBD yang masih terbuka.

## Aturan yang TIDAK boleh dilanggar

**Cakupan produk**
- Hanya Buka Jalan. Tidak ada product registry, product switching, atau tenancy per produk.
  Tabel `products` hanya berisi seed `buka-jalan`.
- Di luar MVP: marketplace kerja, chat publik, leaderboard/ranking, AI matching, app native, SSO lintas organisasi.

**Registrasi & kuota (§8.1–8.2)**
- State: `pending_verification → confirmed | waitlisted | expired | cancelled`; `waitlisted → confirmed | cancelled`; `confirmed → cancelled`. Transisi lain ditolak (409).
- Pending verification **tidak** memesan kuota. Konfirmasi = transaksi + `SELECT … FOR UPDATE` pada baris `labs`.
- Satu registrasi per user/program (`unique(user_id, program_id)`). Retry tidak menggandakan.
- Respons registrasi publik selalu `202` generik (tidak membocorkan akun yang ada).
- Joining info (Zoom) hanya untuk `confirmed` + link sudah dirilis operator.
- Kehadiran (`attendance`) terpisah dari status registrasi. Login Zoom ≠ sesi selesai.

**Paspor & stempel (§8.3)**
- Explore ← simpan jalur sah (`career|skill|business|access|social_project`); ubah jalur → tulis `path_history`, stempel tidak dihapus.
- Connect ← **hanya** konfirmasi fasilitator ter-scope (dari attendance/aktivitas). Peserta tidak bisa klaim. Tidak butuh Explore.
- Start ← action plan valid tersimpan. Tidak butuh Explore/Connect.
- Stempel diterbitkan oleh listener domain event **setelah commit**, idempoten via `unique(passport_id, mission_definition_id)`.
- Tidak ada endpoint admin untuk set stempel bebas. Koreksi = revoke beralasan + audit.
- Progres = stempel aktif / 3 → 0/33/67/100%. Ini **bukan** VOP.

**Action plan & verifikasi (§8.4)**
- `goal` (≤120) & `action` (≤240) wajib; `barrier`, `due_date`, `support_needed` opsional.
- Revisi = versi baru (`supersedes_id`), versi lama ditutup, verifikasi **tidak diwarisi**.
- Self-report (`self_reported_done|in_progress`) tidak pernah otomatis `verified`; butuh review petugas ter-scope; `verifications` append-only.
- Follow-up D+7/30/90 dihitung dari tanggal kegiatan aktual, timezone Asia/Jakarta, sukarela, opt-out menghentikan reminder.

**VOP (§15)**
- `COUNT(DISTINCT user_id)` atas outcome terverifikasi, tidak dicabut, dalam cohort+window. Registrasi, stempel, dan rencana saja **tidak** dihitung. Tampilkan cut-off & denominator; hindari drill-down kelompok kecil.

**Auth, RBAC, keamanan (§5, §9, §16)**
- Browser tidak pernah memegang token: session cookie opaque `HttpOnly; Secure; SameSite=Lax` di BFF Next.js. **Dilarang** `localStorage`/`sessionStorage` untuk token atau data pribadi.
- BFF tidak mempercayai header identitas dari browser.
- Policy server: role + scope (program/lab) + ownership; deny by default. 404 bila perlu menyembunyikan keberadaan.
- Token verifikasi email: disimpan hash, sekali pakai, 30 menit, dikonsumsi via POST (GET hanya halaman konfirmasi), tidak pernah di-log.
- Idempotency key untuk mutasi kritis (scope: actor + route + payload hash).
- Audit log untuk aksi admin, perubahan role/kuota/status, verifikasi, export. Telemetry bebas email/token/free text.
- Admin: session Laravel terpisah + MFA.

**Privasi & netralitas (§1, §9, §16, AC16)**
- Data minimal: nama, email, lab. **Jangan** tambah NIK/KTP, alamat rinci, CV wajib, agama, atau atribut politik.
- Tidak ada field/kolom/segmentasi politik, keanggotaan partai, campaign CRM, ad audience, atau syarat dukungan politik. Tidak ada transfer data ke sistem politik.
- Consent tindak lanjut terpisah dari syarat layanan; disimpan versioned di `consents`.
- Peserta <18 tahun: jangan terima datanya sampai kebijakan usia/wali diputuskan (TBD).

**Frontend (§13)**
- Pertahankan desain P1/P2 (token di `assets/design-tokens.css`, radius 20px, Inter/Plus Jakarta Sans). Jangan salin JS simulasi (`fresh()`, `update()`) sebagai business logic.
- Semua form: loading/empty/error/disabled/retry, error inline, `aria-live`, fokus, keyboard, reduced motion. Target 360px → desktop.
- Halaman pribadi: `noindex`, `Cache-Control: no-store`. Service worker tidak meng-cache data pribadi.
- Label "demo" tetap tampil sampai program resmi dikonfirmasi.

## Referensi

| File | Isi | Kapan dibaca |
|---|---|---|
| `references/blueprint-v1.1.md` | Blueprint lengkap | Selalu untuk bagian yang terkait tugas |
| `references/critical-patterns.md` | Kode pola Laravel/Next.js: konfirmasi kuota, stempel idempoten, policy, BFF, VOP query, test AC | Saat menulis kode inti |
| `references/epic-playbook.md` | Checklist per epic E01–E09 + mapping AC | Saat merencanakan/menutup epic |
| `assets/schema.sql` | Skema MySQL 8 dari §10 | Saat menulis migration |
| `assets/openapi-v1.yaml` | Draft OpenAPI dari §12 | Saat menulis endpoint/BFF/klien |
| `assets/design-tokens.css` | Token CSS P1 | Saat menulis UI |
| `scripts/scaffold_monorepo.sh` | Membuat struktur §17 + ADR + docs | Awal proyek |
| `scripts/check_guardrails.py` | Pemindai pelanggaran aturan di atas | Sebelum menyatakan selesai/PR |

## Subagent pendamping (opsional)

Jika terpasang di `~/.claude/agents/`: `bj-architect` (review vs blueprint/ADR),
`bj-backend` (Laravel), `bj-frontend` (Next.js), `bj-qa` (AC01–AC16),
`bj-privacy-guard` (privasi & netralitas). Delegasikan review akhir ke `bj-qa` dan
`bj-privacy-guard` agar pekerjaan tidak menilai dirinya sendiri.
