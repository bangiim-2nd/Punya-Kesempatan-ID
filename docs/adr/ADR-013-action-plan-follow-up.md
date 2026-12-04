# ADR-013: My Next Step, verifikasi, dan follow-up D+7/30/90 (E06)

- Status: Proposed
- Tanggal: 2026-12-05
- Sumber: Blueprint Buka Jalan v1.1 §8.4, §9, §12, §16; AC06, AC07, AC08, AC11

## Keputusan

### Rencana (My Next Step)
- `POST /me/passports/{id}/action-plans` (Idempotency-Key). `goal` (≤120) dan `action` (≤240) wajib. `barrier`, `support_needed` (≤240), dan `due_date` opsional. `due_date` adalah tanggal kalender WIB dengan batas: tidak di masa lalu dan paling lambat 1 tahun ke depan. Target 7 hari hanya disarankan (nilai default di form), tidak dipaksa.
- **Setiap simpan menghasilkan versi baru.** Versi aktif lama menjadi `superseded` (satu versi aktif dijaga unique DB). Versi baru mulai dari `not_started` dan **tidak mewarisi verifikasi**, karena verifikasi melekat pada laporan milik versi lama.
- Setelah commit, `ActionPlanSaved` memicu stempel **Start** (E05), tanpa prasyarat Explore/Connect.

### Laporan & verifikasi (AC08)
- `POST /me/action-plans/{id}/progress`: peserta hanya bisa mengirim `in_progress`, `blocked`, atau `self_reported_done`. Nilai `verified` ditolak (422). Laporan hanya untuk versi aktif; rencana yang sudah verified menolak laporan baru (409).
- `ReviewProgress` hanya dapat dijalankan **follow_up_officer** ter-scope pada lab atau program peserta. Super Admin, fasilitator, dan pelapor sendiri ditolak.
  - Keputusan `verified` dan `needs_revision` hanya untuk laporan `self_reported_done` **terbaru** pada versi aktif.
  - `revoked` mencabut verifikasi yang berlaku, dicatat sebagai baris baru.
- `verifications` dijaga **append-only di model** (update/delete melempar exception) dan setiap keputusan diaudit. Endpoint HTTP review dibuka di Admin Center (E07, sesi staf + MFA).
- Peserta melihat keputusan terakhir dan alasannya, tanpa identitas petugas.

### Follow-up (AC11)
- `followups:schedule` (tiap jam, idempoten) membuat atau menyelaraskan checkpoint D+7/30/90 dari **`programs.starts_at`** dalam zona WIB, jatuh tempo pukul 09.00 WIB. Untuk 19 Des 2026 hasilnya 26 Des 2026, 18 Jan 2027, dan 19 Mar 2027 (fixture test). Bila jadwal program berubah, checkpoint `scheduled` ikut digeser.
- Status awal mengikuti consent: `scheduled` bila follow_up aktif, `opted_out` bila tidak. Opt-in ulang membuka kembali checkpoint yang belum lewat.
- `followups:remind` hanya mengirim satu email per checkpoint (event_key idempoten) dan **hanya bila consent aktif**. Saat email akan dikirim, consent dan status diperiksa ulang. Isi email tidak memuat rencana.
- **Opt-out** (`ConsentWithdrawn` follow_up) mengubah checkpoint `scheduled` menjadi `opted_out` dan membatalkan email pengingat yang masih antre (`OPTED_OUT`).
- Respons sukarela (`POST /me/follow-ups/{id}/responses`) hanya setelah jatuh tempo:
  - `skip` mengubah status menjadi `skipped`;
  - status kemajuan lain dicatat sebagai self-report pada rencana aktif (tetap butuh review).

### Frontend
- `/buka-jalan/paspor/tindak-lanjut` (menu "Rencana") berisi rencana aktif, laporan kemajuan, salin rencana (lokal ke clipboard), form revisi (versi baru), checkpoint, dan riwayat versi.
- Status ditampilkan jujur: "Selesai menurut laporanmu · menunggu review" ≠ "Terverifikasi petugas".

## Pertanyaan terbuka
- Bentuk bukti verifikasi (`evidence_ref`): saat ini tidak ada unggahan (§8.4: tidak meminta CV/KTP). Dibahas bersama E07.
- Penugasan petugas per peserta (`follow_ups.assigned_to`) dan antrean review dikerjakan di Admin E07.
- Definisi milestone VOP (§15, TBD) diperlukan sebelum laporan VOP (E07).

## Addendum 2026-12-05: hasil review bj-qa & bj-privacy-guard (E05+E06)
Diperbaiki:
- **QA P1 (race AC08):** `ReviewProgress` memakai *locking read* untuk semua pembacaan penentu keputusan, dengan urutan rencana → laporan. Ada test konkurensi multi-proses; kode lama gagal 0/5, kode baru lulus 5/5.
- **Privacy P1 / QA P2:** pembatalan registrasi menghentikan checkpoint dan membatalkan email pengingat yang masih antre. Pengingat dan template juga memeriksa paspor aktif + registrasi confirmed saat kirim.
- **Privacy P2:** respons `POST action-plans` dibuat minimal (id/versi/status), sehingga tidak ada free text di `idempotency_keys`.
- **QA P3:** stempel dan daftar misi dicocokkan per **kode** misi lintas `rule_version` (satu stempel per kode).
- **QA P4:** respons checkpoint saat rencana sudah verified dicatat `responded` tanpa laporan baru.
- **MINOR:**
  - checkpoint `opted_out` ikut digeser saat jadwal berubah;
  - `verified_at` kini tersimpan sampai mikrodetik;
  - revoke pada versi lama tidak mengubah status historisnya;
  - pesan "perlu perbaikan" hanya dari laporan terbaru;
  - kunci idempotency dipertahankan saat galat jaringan;
  - opt-in ulang kembali menerima pengingat (event_key memuat id consent);
  - aturan consent dipusatkan di `hasActive`;
  - kunci audit `path` dihapus.

Ditunda ke E07/E08 atau keputusan PO:
- Tautan berhenti satu klik dan `List-Unsubscribe` di email pengingat.
- `verifications.reason` terstruktur, dan scope review per assignment (`assigned_to`).
- Super Admin pada `RevokeStamp` (break-glass).
- Kebijakan re-award setelah revoke ber-alasan tertentu (`duplicate_account`).
- Listener stempel dengan retry/rekonsiliasi.
- `absent` belakangan tidak mencabut Connect.
- Hak review untuk fasilitator (blueprint "fasilitator atau petugas").
- Cache katalog di batas tengah malam.
- Pemilih multi-paspor.
- AC14 e2e (Playwright/axe).
