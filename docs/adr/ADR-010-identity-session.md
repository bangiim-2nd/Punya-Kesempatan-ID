# ADR-010: Identity, sesi peserta, dan login yang dapat dikonfigurasi (E03)

- Status: Proposed
- Tanggal: 2026-12-06
- Sumber: Blueprint Buka Jalan v1.1 §5, §9, §12, §16; ADR-003; review privacy E01

## Keputusan

### Login dapat dikonfigurasi
- `BJ_LOGIN_METHOD` = `email_link` (default) | `password`. Kedua driver mengimplementasikan `App\Modules\Identity\Contracts\LoginMethod`, dan nilai lain menghentikan boot (fail-fast).
- **email_link:** `POST /auth/login {email}` selalu `202` generik. Tautan sekali pakai dikirim hanya bila akun ada dan aktif, dengan throttle 3 per jam per email (diam-diam).
- **password:** `POST /auth/login {email,password}`. Sandi salah dan email tidak terdaftar menghasilkan `401 INVALID_CREDENTIALS` yang identik, dengan hash dummy untuk menyamakan waktu respons. Akun tanpa sandi atau email yang belum terverifikasi tidak bisa masuk. Sandi diatur lewat tautan email (`/auth/password/forgot` → `/auth/password/reset`) atau `POST /me/password` saat sudah masuk. Kebijakan sandi: minimal 10 karakter, berisi huruf dan angka. Tidak memakai pemeriksaan HIBP, karena itu berarti mengirim data ke pihak ketiga.
- Kolom `users.password` nullable dan hanya terisi pada mode password. Test AC16 mendaftarkan kolom ini secara eksplisit.

### Token email
- Satu tabel `email_verification_tokens` dengan `purpose` = `verify_email` | `login` | `password_reset`. Disimpan sha256, berlaku 30 menit, sekali pakai, dan dikonsumsi lewat UPDATE bersyarat yang atomik.
- **Token dibuat oleh worker outbox saat email dikirim**, bukan saat request. Plaintext tidak pernah tersimpan di `notification_outbox`, `jobs`, atau `failed_jobs`.
- Tautan GET membuka halaman konfirmasi; token baru dikonsumsi via `POST` (§16). Portal menghapus `?t=` dari address bar dengan `history.replaceState`, dan halaman bertoken memakai `Referrer-Policy: no-referrer`.
- Menerbitkan token baru membatalkan token lama dengan purpose yang sama.

### Sesi peserta (BFF)
- Tabel `participant_sessions`: token opaque 64 karakter disimpan sha256, berlaku absolut 7 hari (`BJ_SESSION_TTL_HOURS`), tanpa IP atau user-agent mentah.
- BFF Next.js menyimpan token di cookie `bj_sid` (`HttpOnly; Secure` di production; `SameSite=Lax; Path=/`). Token **dihapus dari body** sebelum respons sampai ke browser.
- Backend hanya membaca `X-Session-Ref` pada request yang lolos `VerifyBffRequest` (`X-BFF-Auth`, `hash_equals`). Middleware ini dipasang di daftar prioritas **sebelum** autentikasi, dan test `/me` menjaga urutan tersebut.
- Proxy BFF generik hanya meneruskan `me` dan `me/*` (allowlist regex, tanpa titik). Endpoint auth punya handler khusus.
- CSRF ditangani berlapis: SameSite=Lax, body JSON wajib (415 bila bukan), dan pemeriksaan `Origin`/`Sec-Fetch-Site` (403).
- Logout mencabut sesi di server sekaligus menghapus cookie. Ganti atau reset sandi mencabut sesi lain.
- Setiap login menerbitkan token baru (anti session fixation).

### Consent
- Append-only di level model: hanya `withdrawn_at` yang boleh diisi, dan hanya sekali; baris tidak bisa dihapus. Pemberian ulang membuat baris baru.
- Peserta mengatur sendiri `follow_up` dan `research_aggregate` lewat `/me/consents`. `service` hanya diberikan saat registrasi (E04).
- Pencabutan memicu `ConsentWithdrawn`, yang akan didengarkan E06 untuk menghentikan pengingat (AC11).

### RBAC
- `User::hasRoleScoped(role, scopeType, scopeId)` mencocokkan secara persis (deny by default). `hasRoleForLab()` menerima assignment pada lab atau program induknya. Super Admin tidak otomatis memiliki role lain (tidak ada `Gate::before`).

### Logging & privasi
- Processor `RedactSensitiveData` dipasang sebagai `tap` di semua channel. Ia menyamarkan email, token 64 karakter, `?t=`, dan kunci sensitif.
- `QueryException` dilaporkan hanya dengan SQLSTATE dan request id, tanpa SQL atau binding.
- `dontFlash` untuk field sensitif. `Model::shouldBeStrict()` aktif di luar production.
- Pengecualian khusus local: channel `mail_dev` (tanpa redaksi) untuk `MAIL_MAILER=log`, agar tautan dev terbaca. Staging/production menolak mailer `log` lewat fail-fast.

## Konsekuensi
- Scheduler wajib berjalan (`outbox:dispatch` tiap menit, `identity:prune` harian). Tanpa scheduler, email tidak terkirim.
- Portal membaca `/auth/config` (di-cache beberapa menit) untuk memilih form login. Mengganti mode login tidak memerlukan build ulang.

## Ditunda (dengan alasan)
- **Login admin + MFA → E07**, bersama UI Admin Center (Inertia). Saat ini belum ada permukaan admin; route web backend kosong.
- **Atestasi usia ≥18 → E04** (formulir registrasi), menunggu keputusan kebijakan usia (TBD §20).
- **Idempotency-Key → E04**, untuk mutasi registrasi, pembatalan, dan seterusnya.
- **`x-nextjs-stale-time` / cache router saat logout:** saat ini ditangani dengan `router.refresh()` setelah logout. Evaluasi ulang di E05 ketika halaman paspor lengkap.

## Pertanyaan terbuka
- Keputusan final email-link vs password (ADR-003).
- Durasi sesi 7 hari: perlu idle timeout tambahan untuk perangkat bersama?

## Addendum 2026-12-06: hasil review bj-qa & bj-privacy-guard
Sudah diperbaiki:
1. **Rate limit per klien, bukan per BFF (BLOCKER).** BFF meneruskan IP pengunjung lewat `X-Client-IP`, dan backend hanya mempercayainya pada request yang lolos `VerifyBffRequest` (`ClientIp::of`).
   - **Syarat deploy:** reverse proxy di depan Next WAJIB *menimpa* `X-Forwarded-For`/`X-Real-IP` dari klien, bukan menambahkannya. Ini dicatat untuk runbook E08.
2. **Token di fragment** (`/verifikasi-email#t=…`, `/masuk/atur-sandi#t=…`). Fragment tidak pernah dikirim ke server, jadi tidak tercatat di access log proxy/CDN.
3. **Throttle tautan email dua lapis:** per (email + IP klien) 3/jam dan per email 10/jam. Pihak lain tidak bisa menghabiskan kuota pemilik akun.
4. **Mode password:** maksimal 5 gagal per 15 menit per akun, dengan respons 401 yang identik (anti credential stuffing).
5. **`EmailVerified` dipicu saat reset sandi** memverifikasi email (kontrak E04). Konsumsi token dan pembaruan user berjalan dalam satu transaksi.
6. **`hasRoleForLab(role, Lab)`:** program induk diambil dari DB, tidak dari pemanggil.
7. **Redaksi log:** objek exception (pesan, `previous`, trace tanpa argumen), `token=` dalam teks bebas, `#t=`, dan channel `emergency`.
8. **Fail-fast dibalik:** semua env kecuali local/testing diperiksa. Level log di dalam stack, secret `test-`/`ci-`, dan `BJ_PORTAL_URL` wajib https.
9. **Outbox:** penerima hilang/nonaktif langsung `failed`/`RECIPIENT_GONE`. Lease diuji.
10. **BFF:** `safeNext` tahan karakter kontrol. Login baru mencabut sesi lama di cookie. Cookie `__Host-bj_sid` di production.

Deviasi yang disengaja:
- **CSRF** memakai Origin/`Sec-Fetch-Site` + JSON wajib + SameSite=Lax, bukan token double-submit (critical-patterns §8). Lapisan ini setara untuk API JSON same-origin tanpa form HTML.

Ditunda (tercatat):
- **E04:** unique consent aktif (race `grant`), listener `EmailVerified` idempoten (event juga muncul pada setiap login email-link), atestasi usia, Idempotency-Key.
- **E06:** listener `ConsentWithdrawn` (hentikan pengingat), retensi `notification_outbox`.
- **E07:** login admin + MFA, audit perubahan role.
- **E08:** timeout SMTP di bawah lease outbox, trigger DB append-only consent, idle timeout sesi, mitigasi timing INSERT outbox, `zend.exception_ignore_args=On`, runbook proxy.
