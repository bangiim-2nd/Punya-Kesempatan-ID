# ADR-017: Keamanan rilis — CSP, HSTS, audit dependensi (E08-a)

- Status: Proposed
- Tanggal: 2026-12-05
- Sumber: Blueprint v1.1 §16, §19 (E08), epic-playbook E08; ADR-003, ADR-014

## Keputusan

### Portal (Next.js)
- **CSP di-enforce pada build produksi** (`Content-Security-Policy`). Sebelumnya masih Report-Only. Di mode dev tetap Report-Only dengan `'unsafe-eval'` dan `ws:` untuk React dev/HMR.
- `script-src 'self' 'unsafe-inline'`: shell statis Cache Components/PPR tidak bisa membawa nonce per-request, sehingga nonce akan memaksa semua halaman menjadi dinamis. Kompensasinya:
  - tanpa skrip atau origin pihak ketiga, dengan `connect-src 'self'`;
  - tanpa `dangerouslySetInnerHTML` (diperiksa guardrail);
  - `object-src 'none'`, `base-uri 'none'`, `form-action 'self'`, `frame-ancestors 'none'`.

  Peninjauan ulang dilakukan bila Next.js mendukung hash/nonce untuk PPR.
- Header lain: `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` (halaman bertoken memakai `no-referrer`), `Permissions-Policy`, dan `Cross-Origin-Opener-Policy: same-origin`.
- Definisi header ada di `apps/web/src/lib/security-headers.ts` dan diuji Vitest.

### Admin Center (Laravel)
- CSP ketat `script-src 'self'` di staging/production, tanpa inline (lihat ADR-014).

### HSTS
- Dimatikan secara default. Aktifkan dengan `BJ_HSTS=true` di portal **dan** backend **setelah** domain dan sertifikat TLS final stabil (§16).
- Nilainya `max-age=31536000; includeSubDomains`, **tanpa** `preload`, karena preload sulit dibatalkan.
- `upgrade-insecure-requests` mengikuti flag yang sama.
- Di backend, HSTS hanya dikirim lewat request HTTPS.

### Audit dependensi
- CI menjalankan `composer audit` dan `pnpm audit --audit-level=moderate`. Build gagal bila ada advisory moderate ke atas.
- Status per 2026-12-05: 0 advisory (Composer, pnpm prod dan dev).

### Rate limit & sesi
Tidak berubah dan sudah diuji:
- login/registrasi/MFA/step-up (ADR-010/011/014);
- `throttle` route admin;
- fail-fast konfigurasi production (debug, cookie secure/encrypt, secret BFF, URL https, session driver database).

## Konsekuensi
- `'unsafe-inline'` pada skrip portal adalah risiko yang diterima dan didokumentasikan. Gate rilis: tidak boleh ada skrip pihak ketiga yang ditambahkan tanpa ADR baru.
- HSTS harus dinyalakan sebagai langkah terpisah di runbook go-live (lihat `docs/runbooks/`).

## Tindak lanjut review E08
- **CSP nonce untuk route privat** (paspor, konfirmasi, `/masuk`): route-route ini sudah dinamis (`connection()`), sehingga nonce per-request layak dipasang lewat middleware tanpa memengaruhi shell publik statis. Dijadwalkan sebelum go-live; **tinjau ulang paling lambat 2027-01-15**.
- Header `List-Unsubscribe` dan `List-Unsubscribe-Post` harus ikut ditandatangani DKIM oleh penyedia email (cek saat konfigurasi SMTP production).
