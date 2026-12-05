# Runbook: Respons Insiden Keamanan & Privasi

Untuk: super admin dan engineer on-call. Prinsip: **batasi dampak dulu, lalu investigasi**. Jangan menulis data pribadi peserta di kanal chat, tiket, atau Issue Log; rujuk dengan ID internal saja.

## 1. Triase (≤ 1 jam)
Tentukan jenis insiden:
- **Akun staf disalahgunakan:** sandi/MFA bocor, sesi dibajak.
- **Kebocoran data:** ekspor, log, tampilan, atau backup.
- **Ketersediaan:** layanan mati, DB rusak.
- **Integritas:** overbooking, stempel/verifikasi tidak sah.

Catat waktu mulai, pelapor, dan sistem terdampak.

## 2. Penahanan
| Situasi | Tindakan |
|---|---|
| Akun staf dicurigai | **Akses & Privasi** → cabut role (semua sesi admin ikut dicabut), atau **Reset MFA** (sandi dikosongkan, undangan baru, sesi dicabut). Keduanya butuh kode MFA super admin. |
| Super admin satu-satunya terdampak | Dari server: `php artisan staff:invite <email-baru> "<nama>" super_admin global`, lalu cabut akun lama lewat Admin. |
| Rahasia BFF bocor | Rotasi `BFF_SERVICE_SECRET` di portal & backend sekaligus, lalu restart. |
| Sesi peserta perlu dicabut massal | `UPDATE participant_sessions SET revoked_at = NOW() WHERE revoked_at IS NULL;` |
| `APP_KEY` bocor | Rotasi `APP_KEY`. Semua sesi admin berakhir, dan **data terenkripsi** (secret MFA, link Zoom) perlu di-reset/diisi ulang. Rencanakan dengan matang. |
| `BJ_BACKUP_KEY` bocor | Rotasi kunci (`backup-restore.md` §5). Anggap berkas backup yang sudah tersalin keluar sebagai bocor. |
| Layanan diserang / beban tidak wajar | Maintenance mode `php artisan down`. Rate limit sudah aktif; tambahkan blokir di reverse proxy/WAF. |

## 3. Investigasi
Sumber bukti:
- **Jejak audit:** Admin → Akses & Privasi → filter `staff.`, `role.`, `pii.viewed`, `report.exported`, `staff.mfa_failed`, `staff.login_failed`.
- **Log aplikasi:** sudah teredaksi (tanpa token/email); korelasikan lewat `request_id`.
- **Tabel:** `sessions` (admin) dan `participant_sessions` (peserta).

Simpan bukti di lokasi terbatas dan terenkripsi. Jangan menyalin data peserta ke luar sistem.

## 4. Pemulihan
- Data rusak/terhapus: `backup-restore.md`.
- Stempel atau verifikasi tidak sah: cabut lewat jalur resmi (RevokeStamp oleh program manager, atau cabut verifikasi di halaman Review dengan alasan). **Jangan** mengubah tabel langsung.
- Overbooking: hentikan promosi waitlist (`BJ_REG_AUTO_PROMOTE=false`), lalu tangani per kasus lewat Admin.

## 5. Notifikasi & pasca-insiden
- Bila data pribadi terdampak, eskalasi ke pengendali data. Identitas resmi penyelenggara masih TBD §20, dan kewajiban pemberitahuan mengikuti regulasi yang berlaku. Jangan mengklaim kepatuhan hukum yang belum diaudit.
- Tulis laporan pasca-insiden tanpa data pribadi: kronologi, akar masalah, tindakan, dan perbaikan (test regresi + ADR bila mengubah keputusan).
