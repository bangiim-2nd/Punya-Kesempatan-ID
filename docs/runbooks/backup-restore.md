# Runbook: Backup & Restore

Untuk: operator/engineer on-call Buka Jalan. Target: RPO ≤ 24 jam, RTO ≤ 4 jam (§16). Keputusan teknis: ADR-018.

## 1. Persiapan (sekali, sebelum go-live)
1. Buat kunci: `php artisan backup:key`. Simpan `BJ_BACKUP_KEY` di `.env` server **dan** di pengelola rahasia tim (di luar server). Catat siapa saja yang memegang akses ke kunci.
2. Pastikan `mysqldump` dan `mysql` tersedia di server. Bila tidak ada di PATH, atur `BJ_MYSQLDUMP_PATH` dan `BJ_MYSQL_PATH`.
3. Pastikan cron scheduler berjalan: `* * * * * php /path/artisan schedule:run`. Jadwal yang aktif:
   - `backup:run`: harian 02:00 WIB;
   - `backup:verify`: Minggu 04:00 WIB.
4. Atur sinkronisasi off-host untuk `BJ_BACKUP_PATH` (default `storage/app/private/backups`) ke object storage dengan versioning. Berkas sudah terenkripsi, jadi kunci **jangan** ikut disalin.
   - Sinkronkan juga **ledger privasi** (`BJ_PRIVACY_LEDGER_PATH`) ke lokasi off-host **terpisah** dari backup DB. Ledger berisi id pengguna dan jenis tindakan, tanpa nama/email.
   - Disarankan memakai akun MySQL khusus backup (`BJ_BACKUP_DB_USERNAME`/`BJ_BACKUP_DB_PASSWORD`) yang punya hak dump serta CREATE/DROP untuk DB uji restore. Dengan begitu akun aplikasi tetap berhak minimum.
   - Server production: **Linux**. Berkas dibuat dengan umask 0077, dan izin 0600/0700 tidak berlaku di Windows. Backup ditulis secara streaming, sehingga tidak ada dump plaintext di disk.
5. **Uji restore sebelum live (wajib):** `php artisan backup:verify` harus mengeluarkan "Uji restore OK". Catat durasinya di log rilis.

## 2. Pemeriksaan rutin (mingguan)
- Cek keluaran `backup:verify` di log scheduler. Bila **GAGAL**, tindak lanjuti di hari yang sama: cek ruang disk, kredensial DB, dan `BJ_BACKUP_KEY`.
- Pastikan ada berkas backup ≤ 24 jam terakhir: `ls -lt storage/app/private/backups | head`.

## 3. Pulihkan ke database terpisah (investigasi / pemulihan sebagian)
```bash
php artisan backup:restore bukajalan-YYYYmmdd-HHMMSS-xxxxxx.sql.gz.enc            # → <db>_restore
php artisan backup:restore <file> --database=bukajalan_investigasi                 # nama DB lain
```
Data di DB hasil restore adalah data pribadi. Batasi aksesnya, catat alasannya di Issue Log **tanpa** identitas peserta, dan hapus DB setelah selesai: `DROP DATABASE <nama>;`.

## 4. Pemulihan penuh database utama (bencana)
1. Umumkan insiden (lihat `incident-response.md`) dan catat waktu mulai (untuk mengukur RTO).
2. `php artisan down` (portal menampilkan error; BFF tidak menerima mutasi).
3. Pilih backup terakhir yang valid. Cocokkan sha256 dengan manifest `.json`: `sha256sum <file>`.
4. Buat salinan kondisi DB rusak bila memungkinkan, untuk forensik: `mysqldump ... > rusak.sql` (simpan terenkripsi).
5. `php artisan backup:restore <file> --into-primary --force`
6. `php artisan migrate --force` (bila backup berasal dari versi skema lebih lama).
6a. **Wajib:** `php artisan privacy:reapply`. Perintah ini menerapkan ulang anonimisasi dan penarikan consent yang terjadi **setelah** backup dibuat, dari ledger di luar DB (`BJ_PRIVACY_LEDGER_PATH`). Tanpa langkah ini, data peserta yang sudah dihapus atau berhenti langganan akan hidup kembali.
7. Verifikasi:
   - `php artisan backup:verify` (opsional);
   - login staf + MFA;
   - satu journey uji dengan akun fiktif;
   - jumlah registrasi terkonfirmasi per lab ≤ kapasitas (tidak ada overbooking).
8. `php artisan up`. Catat waktu selesai (RTO) dan rentang data yang hilang (RPO).
9. Email outbox yang tertunda dikirim ulang otomatis oleh `outbox:dispatch`, karena `event_key` unik mencegah pengiriman ganda.

## 5. Rotasi kunci backup
1. `php artisan backup:key` → pasang kunci baru di `.env` dan pengelola rahasia.
2. **Simpan kunci lama** selama masa retensi (default 14 hari) karena backup lama masih membutuhkannya.
3. Jalankan `php artisan backup:verify` dengan kunci baru.
4. Setelah semua backup lama melewati retensi, hapus kunci lama dari pengelola rahasia.
