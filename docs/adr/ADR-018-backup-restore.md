# ADR-018: Backup terenkripsi & uji restore (E08-c)

- Status: Proposed
- Tanggal: 2026-12-05
- Sumber: Blueprint v1.1 §16 ("backup harian, RPO 24 jam/RTO 4 jam, uji restore sebelum live"; "export terbatas, encrypted at rest"), AC15; ADR-017

## Keputusan
- **Mekanisme:** `mysqldump --single-transaction` (snapshot konsisten InnoDB tanpa mengunci tabel) → gzip → enkripsi streaming libsodium `crypto_secretstream_xchacha20poly1305`. Enkripsi diautentikasi per frame 64 KiB, dengan tag FINAL untuk mendeteksi pemotongan.
  - Format berkas: `BJBK1` + header (24 B) + frame `[u32 panjang][ciphertext]`.
  - Panjang frame yang tidak sesuai, byte yang dimodifikasi, atau kunci yang salah membuat restore **gagal**.
- **Kunci `BJ_BACKUP_KEY`** (base64 32 byte, dibuat dengan `php artisan backup:key`) **terpisah dari APP_KEY**, supaya keduanya bisa dirotasi sendiri-sendiri. Salinan kunci wajib disimpan di pengelola rahasia di **luar** server; tanpa kunci, backup tidak bisa dipulihkan. Production menolak boot bila kunci tidak valid (fail-fast).
- **Plaintext:** SQL mentah hanya ada sementara di `storage/app/private/backup-tmp` (0600) dan selalu dihapus (`finally`). Kredensial MySQL dikirim lewat `--defaults-extra-file` sementara (0600, dihapus segera setelah klien selesai), bukan argumen proses.
- **Manifest** (`.json` berdampingan) berisi nama berkas, waktu, sha256, ukuran, dan **jumlah baris per tabel**. Isinya bukan data pribadi; dipakai untuk verifikasi.
- **Jadwal:**
  - `backup:run` setiap hari pukul 02:00 WIB (RPO ≤ 24 jam), sekaligus menghapus backup > `BJ_BACKUP_KEEP_DAYS` (default 14).
  - `backup:verify` setiap Minggu pukul 04:00 WIB: backup → restore ke `<db>_restore_check` → cocokkan jumlah baris → hapus DB sementara. Durasi dilaporkan sebagai ukuran RTO.
- **Restore** secara default dilakukan ke database terpisah (`<db>_restore`). Restore ke database utama hanya dengan `--into-primary --force` dan maintenance mode (lihat runbook).
- **Salinan di luar server (off-host)** adalah tanggung jawab infrastruktur (object storage dengan versioning/immutability), karena tujuan dan kredensialnya belum diputuskan (TBD hosting).

## Konsekuensi
- AC15 "backup berhasil dipulihkan" diuji otomatis di `tests/Operations/BackupRestoreTest.php` (MySQL nyata) dan bisa diulang kapan saja dengan `php artisan backup:verify`.
- Uji lokal 2026-12-05: database dev dipulihkan dan dicocokkan dalam ±3,6 detik. Angka ini bukan klaim SLA; ukur ulang di staging dengan volume pilot.
- AC15 "email failure dapat di-retry" dicakup `OutboxTest` (backoff → gagal permanen, idempoten). "Kuota konsisten setelah retry" dicakup test idempotensi dan konkurensi registrasi (AC04).

## Pertanyaan terbuka
- Tujuan penyimpanan off-host dan masa simpan backup (mengikuti kebijakan retensi TBD).
- Prosedur rotasi `BJ_BACKUP_KEY`: backup lama tetap butuh kunci lama selama masa retensinya.

## Tindak lanjut review E08 (bj-qa & bj-privacy-guard)
- **Streaming:** stdout `mysqldump` langsung dikompres dan dienkripsi, dan restore mendekripsi langsung ke stdin `mysql`. **Tidak ada dump plaintext di disk.** Satu-satunya berkas sementara adalah kredensial MySQL (umask 0077, dihapus segera).
- **Kunci divalidasi sebelum dump.** Berkas ditulis sebagai `.partial` lalu di-rename; bila gagal, berkas parsial dihapus. Sisa berkas sementara/parsial yang lebih tua dari 60 menit disapu di awal backup.
- **Verifikasi:** jumlah baris diambil sebelum dump dan hanya untuk tabel domain. Tabel volatil (sesi, cache, antrean, audit, outbox, token, idempotency) tidak dibandingkan, sehingga tidak ada alarm palsu mingguan.
- **Guard restore:**
  - nama target divalidasi **sebelum** DDL apa pun;
  - perbandingan dengan DB utama **tidak peka huruf besar-kecil** (MySQL Windows/macOS);
  - target yang sudah berisi tabel ditolak kecuali `--force`.
- **Akun MySQL khusus backup** bersifat opsional (`BJ_BACKUP_DB_USERNAME`/`PASSWORD`) untuk hak CREATE/DROP uji restore. Akun aplikasi tetap berhak minimum.
- **Restore menghidupkan kembali data yang sudah dihapus:** diatasi dengan ledger privasi di luar DB dan langkah wajib `php artisan privacy:reapply` setelah restore (runbook §4, ADR-019).
