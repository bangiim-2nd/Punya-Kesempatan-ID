# ADR-014: Admin Center — session staf terpisah + MFA TOTP (E07-a)

- Status: Proposed
- Tanggal: 2026-12-05
- Sumber: Blueprint Buka Jalan v1.1 §5 ("Admin memakai session Laravel terpisah dengan MFA staf"), §9, §14, §16; ADR-002, ADR-003, ADR-010

## Keputusan
- **Stack:** Admin Center berupa Laravel + **Inertia + React** (TypeScript, Tailwind 4, token `@bukajalan/design-tokens`), dilayani di `/admin` pada backend (target `admin.punyakesempatan.id`). Tidak ada font atau aset pihak ketiga; plugin font bawaan Laravel (bunny.net) dihapus.
- **Session terpisah:** guard `staff` memakai session Laravel dengan cookie `bj_admin_session` (HttpOnly, SameSite=Lax, Secure di production). Session ini tidak memberi akses ke API peserta, yang tetap memakai BFF + `bj_sid`. Guard default backend = `staff`, sehingga `sessions.user_id` terisi dan sesi staf dapat dicabut.
- **Siapa staf:** akun aktif yang memiliki minimal satu `role_assignments`. Bila role dicabut, staf dikeluarkan pada request berikutnya. Login staf **selalu** sandi + MFA, tidak terpengaruh `BJ_LOGIN_METHOD`.
- **Sandi staf:** minimal 12 karakter dengan huruf besar, huruf kecil, dan angka. Diatur lewat tautan undangan sekali pakai (token hash, 30 menit, di fragment `#t=`, dikonsumsi via POST). Mengatur sandi mencabut sesi staf lama.
- **MFA TOTP:** RFC 6238 (SHA1, 30 detik, 6 digit), diimplementasikan langsung dan diuji dengan vektor RFC Appendix B.
  - Secret disimpan terenkripsi dan baru aktif setelah dikonfirmasi.
  - Toleransi ±1 langkah; `last_used_step` mencegah replay.
  - 8 kode pemulihan, disimpan hash, sekali pakai, dan ditampilkan sekali.
  - Tanpa SMS.
- **Alur:** masuk (sandi) → `/admin/mfa` (aktivasi bila belum, tantangan bila sudah) → Admin Center. Session diregenerasi setiap kali hak meningkat.
- **Rate limit:** 5 percobaan sandi per email+IP per 10 menit dan 5 percobaan MFA per akun per 10 menit, dengan pesan error yang identik.
- **Undangan staf:** `php artisan staff:invite {email} {nama} {role} {scope_type} {scope_id?}`. Matriks role × scope dijaga CHECK constraint (ADR-009). Perubahan role diaudit (`role.assigned`), dan email undangan dikirim lewat outbox.
- **Audit:** `staff.mfa_enrolled`, `staff.login`, `staff.password_set`, `role.assigned`.
- **Respons admin:** `Cache-Control: no-store`, `X-Robots-Tag: noindex`, `X-Frame-Options: DENY`, dan `<meta robots noindex>`.
- **Data yang dibagikan ke semua halaman (Inertia shared props):** hanya nama staf + role ter-scope (tanpa email).

## Operasi (E07-b)
- **Scope:** menu tampil sesuai role, tetapi otorisasi tetap di server (`StaffScope` + action domain). Akses di luar scope ditolak: 403 untuk role yang tidak punya scope, 404 untuk program/lab milik orang lain. **Super admin tidak otomatis melihat data peserta**; akses operasional butuh role ber-scope.
- **Kehadiran (fasilitator, scope lab):** roster berisi nama peserta terkonfirmasi saja, tanpa email/kontak. Status hadir/selesai/tidak hadir dicatat manual (login Zoom ≠ selesai). Connect hanya lewat konfirmasi eksplisit untuk peserta hadir/selesai, melalui `RecordAttendance` → `StampIssuer` (idempoten).
- **Review (petugas tindak lanjut, scope program/lab):** antrean berisi laporan "selesai" terbaru pada rencana aktif. Keputusan "perlu revisi" wajib memakai kode alasan terstruktur, ditambah catatan opsional ≤240 karakter yang tampil ke peserta.
- **Program & Lab (program manager, scope program):** status, jendela pendaftaran (input dibaca sebagai WIB, disimpan UTC), kapasitas ≥ jumlah terkonfirmasi (dicek di bawah lock). Lab `open` → `PromoteWaitlist` FIFO. Link Zoom wajib `https://`, disimpan terenkripsi, dirilis eksplisit, dan **tidak pernah** masuk audit (hanya nama field).
- **Registrasi (program manager):** email disamarkan (`a***@domain`), maksimal 500 baris, tanpa ekspor (ekspor terbatas & beraudit di E07-c).
- **Audit:** `pii.viewed` (view + jumlah baris) setiap kali roster, antrean review, atau daftar registrasi dibuka; `lab.updated`, `program.updated` (per field), ditambah audit bawaan action (`attendance.recorded`, `progress.{keputusan}`).

## Pertanyaan terbuka
- ~~Reset MFA staf yang kehilangan ponsel dan kode pemulihan~~ → diputuskan di ADR-016 (step-up super admin + audit; aturan empat mata menyusul).
- Durasi session staf (saat ini 120 menit, idle) dan re-autentikasi untuk aksi sensitif (ekspor).
- WebAuthn/passkey sebagai opsi MFA tambahan (pasca-pilot).

## Tindak lanjut review E07 (bj-qa & bj-privacy-guard)
- **History browser (Inertia):** semua halaman admin mengirim `encryptHistory`. History dibersihkan (`clearHistory`) saat logout, saat sesi absolut berakhir, dan setelah MFA lolos (halaman setup MFA tidak tersisa). Kunci enkripsi dikelola Inertia di sessionStorage dan bukan data aplikasi.
- **Header & CSP:** `AdminSecurityHeaders` berlaku untuk **seluruh** `/admin`, termasuk halaman masuk dan atur sandi: no-store, noindex, `X-Frame-Options: DENY`, nosniff, no-referrer. CSP ketat (`frame-ancestors 'none'`, `script-src 'self'`) dipasang di staging/production.
- **Sesi absolut:** 8 jam (`BJ_ADMIN_ABSOLUTE_SESSION_MINUTES`) di samping idle 120 menit. Setelahnya, login dan MFA ulang. Logout diaudit (`staff.logout`).
- **Role di shared props** baru dikirim setelah MFA lolos, tanpa `scope_id`.
- **Kredensial staf terpisah dari peserta:**
  - Undangan memakai purpose token `staff_invite`, yang hanya diterima `/admin/atur-sandi`.
  - Lupa/reset sandi peserta mengabaikan akun ber-role (tetap 202 generik).
  - Setiap perubahan sandi mencabut sesi portal dan admin.
  - Peserta bersandi yang pertama kali menjadi staf: sandinya dikosongkan dan ia wajib atur sandi via undangan staf.
- **MFA:**
  - Lockout progresif: 15 kegagalan per akun per 24 jam, lalu terkunci sampai super admin mereset MFA.
  - Audit `staff.mfa_failed` dan `staff.login_failed` (tanpa email).
- **Fail-fast production:** `APP_URL` wajib https (link undangan) dan `SESSION_DRIVER=database` (pencabutan sesi staf).
