# Checklist UAT & Release Gate (E08)

Untuk: tim produk/operasi dan engineer yang menandatangani rilis pilot. Isi kolom **Hasil UAT** di staging dengan akun fiktif (`@example.test`). Kolom "Bukti otomatis" adalah test yang sudah lulus di CI/lokal. UAT manual tetap diperlukan untuk konten, bahasa, dan alur operasional nyata.

| AC | Kriteria (Blueprint §18) | Bukti otomatis | Cek manual UAT | Hasil UAT |
|---|---|---|---|---|
| AC01 | Agenda & lab publik tampil; draft/link privat tidak terekspos | `Feature/Catalog/PublicCatalogTest`, E2E journey | Bandingkan agenda & lab dengan konten resmi | ☐ |
| AC02 | Pilih lab mengisi form; nama/email invalid ditolak server | `Feature/Registration/RegistrationFlowTest`, Vitest BFF | Coba isian tidak valid di 360px | ☐ |
| AC03 | Verifikasi + kuota → 1 registrasi confirmed + 1 paspor; retry tidak menggandakan | `RegistrationFlowTest`, E2E journey | Klik tautan verifikasi dua kali | ☐ |
| AC04 | Dua request bersamaan untuk slot terakhir tidak keduanya confirmed | `tests/Concurrency/LastSlotTest` (multi-proses MySQL) | — | ☐ |
| AC05 | Waitlist/cancelled tidak mendapat joining info | `RegistrationFlowTest`, `AdminOperationsTest` (https, rilis eksplisit) | Uji dengan peserta waitlist | ☐ |
| AC06 | Pengguna A tidak bisa mengakses paspor/rencana B | `PassportTest`, `ActionPlanTest` | — | ☐ |
| AC07 | Explore sekali; Connect hanya fasilitator; Start dari rencana valid | `PassportTest`, `AdminOperationsTest`, `E07ReviewRegressionTest`, E2E journey | Fasilitator mengonfirmasi Connect di sesi uji | ☐ |
| AC08 | Self-report butuh review petugas ter-scope; revisi tidak mewarisi verifikasi | `ActionPlanTest`, `AdminOperationsTest`, E2E journey | Petugas memverifikasi & mencabut verifikasi | ☐ |
| AC09 | Progres 0/3–3/3 benar; reload mempertahankan data | `PassportTest`, E2E journey (3 dari 3 stempel) | Reload paspor di ponsel | ☐ |
| AC10 | Filter katalog; draft/expired tidak tampil; sumber & syarat terlihat | `OpportunityCatalogTest`, `AdminCurationAccessTest` | Kurasi 3 peluang nyata (editor → PM publish) | ☐ |
| AC11 | D+7/30/90 tepat WIB; opt-out menghentikan reminder | `Unit/FollowUp/CheckpointScheduleTest`, `FollowUpTest` | Cek tanggal checkpoint untuk kegiatan 19 Des | ☐ |
| AC12 | VOP dedup user; tanpa milestone dicabut/tanpa verifikasi | `ReportTest` (+ kontrol negatif), `E07ReviewRegressionTest` | Cocokkan laporan dengan hitungan manual kecil | ☐ |
| AC13 | Admin ter-scope; audit tercatat; ekspor dibatasi | `AdminOperationsTest`, `AdminCurationAccessTest`, `E07PrivacyHardeningTest`, `RbacTest` | Login sebagai tiap role; cek jejak audit | ☐ |
| AC14 | 360px/tablet/desktop; keyboard, fokus, kontras, reduced motion | E2E `a11y.spec.ts` (axe WCAG 2.1 AA) | Uji screen reader (TalkBack/VoiceOver) di 1 alur | ☐ |
| AC15 | Backup dipulihkan; email gagal di-retry; kuota konsisten setelah retry | `tests/Operations/BackupRestoreTest`, `OutboxTest`, test idempotensi registrasi | `php artisan backup:verify` di server target | ☐ |
| AC16 | Tanpa syarat/transfer/tracking politik; perlindungan usia sebelum live | Guardrail `check_guardrails.py`, review `bj-privacy-guard` | Baca ulang semua teks publik & email | ☐ |

## Gate keamanan & operasional
- [ ] CI hijau, termasuk audit dependensi.
- [ ] CSP portal di-enforce dan tidak ada pelanggaran di E2E. HSTS dinyalakan setelah domain/TLS final (`deploy-go-live.md` §4).
- [ ] `backup:verify` OK di server target; RTO dicatat.
- [ ] Load test 100 VU diukur dan hasilnya dicatat (`load-test.md`).
- [ ] Runbook dibaca tim on-call: `deploy-go-live.md`, `backup-restore.md`, `incident-response.md`.
- [ ] Minimal dua super admin aktif ber-MFA. Semua staf pilot diundang dengan role ber-scope minimal.

## Keputusan yang harus ada sebelum label demo dihapus (§20, `docs/TBD.md`)
- [ ] Identitas resmi penyelenggara/pengendali data dan notice privasi final. Penyelenggara sudah tampil di portal; **pengendali data** dan perjanjian pemrosesan harus dinyatakan sebelum go-live (ADR-008).
- [ ] Program resmi, jadwal, kapasitas lab, dan link Zoom.
- [ ] Kebijakan usia (<18) dan wali.
- [ ] Retensi data dan alur permintaan penghapusan.
- [ ] Definisi milestone VOP dan ambang publikasi.
- [ ] Approval publish konten.

**Tanda tangan rilis:** nama/peran · tanggal · keputusan (go / no-go) · catatan risiko yang diterima.
