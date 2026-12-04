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

## Addendum 2026-12-07: hasil review bj-privacy-guard
Diperbaiki:
1. **B1: pendaftaran pihak ketiga.** Token `verify_email` kini diikat ke registrasi (`email_verification_tokens.subject_id`). Hanya klik tautan untuk registrasi *itu* yang mengonfirmasinya, dan consent/atestasi usia baru tercatat pada saat itu.
   - Login email-link dan reset sandi **tidak** lagi mengonfirmasi registrasi apa pun, sehingga opt-out tidak bisa "hidup lagi" lewat login.
   - Email verifikasi menyebut program, lab, pilihan tindak lanjut, dan pernyataan usia, dengan teks "jika bukan kamu, abaikan — pendaftaran tidak akan diproses".
   - Kiriman ulang selagi pending menerbitkan tautan baru dan membatalkan tautan lama. Email untuk registrasi yang sudah tidak pending dibatalkan (`NO_LONGER_RELEVANT`).
2. **P1:** akun yang belum terverifikasi disapa generik ("Halo,"), sehingga nama dari formulir anonim tidak dikirim ke alamat pihak ketiga. Nama berisi URL, domain, atau `@` ditolak.
3. **MINOR:**
   - Joining info hanya muncul bila `joining_info_released_at <= now()`.
   - Hash payload idempotency memakai HMAC (`APP_KEY`).
   - Docblock `ClientIp` kini jujur: HMAC(IP) disimpan 24 jam sebagai pseudonim.
   - Teks opt-in menyebut kanal (email), pihak yang menghubungi (tim Buka Jalan), larangan berbagi, dan bahwa persetujuan dapat dicabut.
   - `demo:registration` memvalidasi aksi dan hanya berlaku untuk program `is_demo`.

Diterima / ditunda (wajib sebelum go-live):
- **P2: retensi.** User yang tidak pernah terverifikasi, registrasi `expired`, dan `notification_outbox` belum punya job penghapusan. Tugas E08, dengan usulan default N = 30 hari untuk user tak terverifikasi tanpa registrasi aktif.
- **P3: usia.** Atestasi ≥18 kini hanya bisa dicatat pemilik email. Kebijakan usia/wali final dan prosedur bila ada peserta <18 (hapus + kanal laporan) tetap wajib sebelum go-live.
- **Timing enumerasi** (selisih milidetik antara email baru dan akun yang sudah confirmed) diterima sebagai risiko residual, karena throttle 5/menit/IP dan respons generik.
- **Notice privasi final** (pengendali, tujuan, penerima, retensi, kontak) menggantikan `draft-0.1`.
- **Reaktivasi setelah cancel** (ADR-005) harus diputuskan, karena kombinasi dengan pendaftaran palsu bisa mengunci korban.

## Addendum 2026-12-07: hasil review bj-qa
Diperbaiki:
1. **PENTING-1: deadlock.** Ada satu urutan lock untuk semua perubahan kursi, yaitu **lab → registrasi** (`LabLock`), dengan `DB::transaction(attempts: 3)`. Listener konfirmasi tidak menggagalkan respons verifikasi; kegagalannya di-`report()`.
   - Test konkurensi pembatalan (multi-proses, jeda paksa di dalam lock) ditambahkan.
   - Kontrol negatif dengan kode lama menghasilkan `ERR:40001` (deadlock) pada 2 dari 3 skenario.
2. **PENTING-2:** lingkup Idempotency-Key memakai **path konkret**, bukan template route.
3. **PENTING-3:** konfirmasi memeriksa ulang status. Program yang tidak `published` lagi, atau lab `closed`, membuat registrasi `expired` tanpa email.
4. **MINOR:**
   - TTL pending dihitung dari kiriman terakhir (`updated_at`).
   - Submit kembar ditangani.
   - Barrier test diverifikasi (`BARRIER_MISSED` = gagal).
   - Fallback consent memakai locking read.
   - Template `registration.expired` dihapus.
   - Form menampilkan error field tanpa input (versi notice) dan memindahkan fokus ke field invalid pertama; dialog batal memindahkan fokus.

Ditunda:
- **Kebijakan program yang sudah dimulai** untuk registrasi pending: saat ini tetap dikonfirmasi bila program masih `published`.
- **E07:** semantik lab `full` (memblokir promosi walau ada kursi), kenaikan kapasitas / buka ulang lab memicu `PromoteWaitlist` + audit, dan perubahan lab setelah confirmed.
- **E08:**
  - test komponen web (Testing Library) atau Playwright untuk prefill `?lab=` dan kunci idempotency;
  - load test 100 VU termasuk pembatalan serentak;
  - runbook: throttle 5/menit/IP berisiko 429 untuk pendaftaran massal dari satu Wi-Fi acara.
