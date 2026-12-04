# ADR-011: Registrasi, kuota atomik, waitlist, dan kebijakan TBD (E04)

- Status: Proposed
- Tanggal: 2026-12-07
- Sumber: Blueprint Buka Jalan v1.1 §8.1–8.2, §12, §16, §20; ADR-005; AC02–AC05, AC15, AC16

## Keputusan

### Alur
1. `POST /api/v1/programs/{slug}/registrations` hanya bisa dipanggil lewat BFF (CSRF, IP klien), dengan throttle per IP klien dan **Idempotency-Key wajib**. Payload yang valid selalu dibalas `202 {"status":"received"}`, baik akun baru, akun lama, maupun yang sudah terdaftar.
2. Registrasi dibuat `pending_verification` dan **tidak memesan kuota**. Tautan verifikasi (fragment `#t=`) dikirim lewat outbox dengan throttle per (email + IP).
3. Klik tautan memicu `POST /auth/verify-email`, lalu `EmailVerified`, lalu `ConfirmPendingRegistrations` (sinkron, setelah commit), lalu `ConfirmRegistration`:
   - transaksi + `SELECT … FOR UPDATE` pada baris lab + hitungan confirmed yang juga di-lock;
   - kursi tersedia → `confirmed` + paspor + email; penuh atau lab tidak `open` → `waitlisted` (`waitlisted_at` untuk urutan FIFO) + email;
   - idempoten: event yang sama (mis. login email-link berikutnya) tidak memproses ulang.
4. Pembatalan oleh owner: `POST /me/registrations/{id}/cancel` (Idempotency-Key wajib). Dalam transaksi yang sama, kursi dilepas, paspor ditutup, dan, bila diaktifkan, daftar tunggu tertua dipromosikan (`PromoteWaitlist`, lab di-lock dan kapasitas dihitung ulang setiap kali).
5. `registrations:expire` (tiap 15 menit) mengubah pending yang lewat `BJ_REG_PENDING_TTL_HOURS` (default 72 jam) menjadi `expired`, tanpa email karena alamatnya belum terbukti.
6. Joining info (Zoom) hanya bisa diambil lewat `GET /me/registrations/{id}/joining-info`, dengan syarat: owner, `confirmed`, dan `joining_info_released_at` terisi. Kolomnya terenkripsi dan tidak pernah dikirim lewat email. Portal hanya merender tautan `https://`.

### Perlindungan akun & data
- **Akun lama tidak diambil alih:** nama dan email user yang sudah ada tidak diubah oleh kiriman anonim. Niat consent dan atestasi usia disimpan di baris registrasi pending dan **baru menjadi `consents` setelah email terbukti**.
- Selama status masih pending, kiriman terakhir berlaku (mis. ganti lab). Setelah confirmed, waitlisted, atau cancelled, kiriman baru tidak mengubah apa pun.
- Registrasi lain hanya dapat diakses owner (404 untuk milik orang lain, AC06).
- Data yang diminta: nama, email, lab, consent layanan, atestasi ≥18, dan opt-in tindak lanjut (opsional, tidak dicentang secara default).

### Kebijakan TBD (§20) — default paling aman, dapat dikonfigurasi
| Kebijakan | Default | Konfigurasi |
|---|---|---|
| Usia | **Hanya ≥18** lewat atestasi wajib, tanpa tanggal lahir. Nilai lain ditolak saat boot. | `BJ_AGE_POLICY=adults_only` |
| Pending kedaluwarsa | 72 jam. Setelah expired boleh daftar ulang (baris expired dihapus, karena tidak pernah memegang kuota/paspor). | `BJ_REG_PENDING_TTL_HOURS` |
| Pembatalan | Owner boleh membatalkan sampai program dimulai. | `BJ_REG_CANCEL_CUTOFF_MINUTES` |
| Promosi waitlist | Otomatis FIFO saat peserta confirmed membatalkan. | `BJ_REG_AUTO_PROMOTE` |
| Kapasitas lab | Data operator. Seed demo = 0, sehingga konfirmasi jatuh ke waitlist (gagal aman). | Admin (E07) / `demo:registration` (UAT) |

### Idempotency-Key
- Lingkup kunci: (key, aktor, route). Aktor = `u:<ULID>` atau `ip:<HMAC(IP)>`; IP mentah tidak disimpan. Disimpan 24 jam lalu di-prune oleh `identity:prune`.
- Payload sama diputar ulang (`Idempotent-Replayed: true`). Payload beda menghasilkan `409 IDEMPOTENCY_MISMATCH`.
- Dua permintaan kembar yang tiba persis bersamaan bisa sama-sama dieksekusi, tetapi aksinya sendiri idempoten (unique `user+program`, `event_key` outbox, state machine).

### Pengujian
- **AC04:** `tests/Concurrency/LastSlotTest.php` menjalankan proses PHP terpisah yang dilepas serentak (barrier waktu) di MySQL dengan `DatabaseTruncation`. Kontrol negatif sudah dijalankan: tanpa lock, test gagal 0/5.
- **AC02/03/05:** `tests/Feature/Registration/RegistrationFlowTest.php`. Alur browser (pilih lab → form → verifikasi → konfirmasi / daftar tunggu) diuji manual dengan Chrome headless di 360px.

## Konsekuensi
- Membuka pendaftaran program resmi = mengisi `registration_opens_at`/`closes_at` dan kapasitas lab. Di production ini lewat Admin Center (E07, diaudit). `demo:registration` ditolak di production.
- Cancelled tidak bisa mendaftar ulang di program yang sama (unique `user+program`); lihat pertanyaan terbuka ADR-005.

## Pertanyaan terbuka
- Kebijakan usia/wali final (§16) dan kriteria peserta.
- Kebijakan pembatalan, biaya, dan reaktivasi setelah cancel.
- Perubahan lab setelah confirmed (blueprint: atomik dan tunduk kapasitas), belum dibuat.
- Persetujuan pemilik produk untuk promosi waitlist otomatis (ADR-005 menyebut "perlu persetujuan").
