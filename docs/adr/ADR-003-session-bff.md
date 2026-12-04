# ADR-003: Session BFF, tanpa token di browser

- Status: Proposed — TBD login (bisa dikonfigurasi; diimplementasikan E03, lihat ADR-010)
- Tanggal: 2026-12-04
- Sumber: Blueprint Buka Jalan v1.1 §5, §16, §20

## Keputusan
- Cookie opaque `bj_sid` (`HttpOnly; Secure; SameSite=Lax`) dikelola BFF Next.js. Browser tidak pernah memegang token API; dilarang `localStorage`/`sessionStorage` untuk token atau data pribadi.
- BFF meneruskan referensi sesi + `X-BFF-Auth` (shared secret server-side) ke Laravel; header identitas dari browser tidak dipercaya.
- Admin memakai session Laravel terpisah + MFA.
- **Mekanisme login peserta = TBD.** Keputusan sementara (4 Des 2026): dibuat **bisa dikonfigurasi** lewat `config('bukajalan.login_method')` / env `BJ_LOGIN_METHOD`, dengan default usulan `email_link`. Implementasi di E03 di balik interface `App\Modules\Identity\Contracts\LoginMethod`.

## Konsekuensi
- Tabel `users` tidak punya kolom `password` (data minimal). Jika driver `password` dipilih, tambahkan lewat migration baru, plus alur reset password, rate limit, dan kebijakan kekuatan password.
- `email_verification_tokens` (hash sha256, 30 menit, sekali pakai, dikonsumsi via POST) dipakai di kedua driver: email-link memakainya untuk login, password memakainya untuk verifikasi awal.
- Kontrak BFF wajib dibuktikan dengan integration test sebelum go-live (§5).

## Pertanyaan terbuka
- Email-link vs password: siapa yang memutuskan dan kapan (sebelum E03 selesai)?
- Durasi session peserta dan kebijakan "ingat saya".
