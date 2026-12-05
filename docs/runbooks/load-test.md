# Runbook: Load test pilot (100 VU)

Target teknis usulan §16 (ukur, **jangan diklaim sebagai SLA**):
- p95 API/halaman baca < 500 ms;
- p95 mutasi < 1 s;
- error < 1%;

pada 100 virtual user di **staging**. Email eksternal tidak ikut diukur, karena dikirim lewat outbox terjadwal di luar jalur request.

## Skenario (`loadtest/k6-pilot.js`)
| Skenario | VU | Isi |
|---|---:|---|
| publik | 40 | `/`, `/buka-jalan/00`, `/tentang` |
| paspor | 50 | halaman `/buka-jalan/paspor` + `GET /api/bff/me/passports/{id}` (peserta login) |
| mutasi | 10 | `PUT /api/bff/me/passports/{id}/path` (ganti jalur; idempoten; melewati BFF + CSRF) |

Total puncak 100 VU, dengan ramp 1 menit, tahan 3 menit, lalu turun.

## Langkah
1. Staging sudah di-deploy sesuai `deploy-go-live.md` (build produksi, cache config). Database staging **bukan** production.
2. Di server staging: `php artisan loadtest:prepare 100 --output=/tmp/lt.csv`
   - Perintah ini membuat `loadtest.N@example.test` (fiktif) dengan registrasi terkonfirmasi, paspor, dan sesi BFF. Ditolak di production.
   - Berkas CSV berisi token sesi (**rahasia**, 0600). Pindahkan ke mesin penguji lewat kanal aman.
3. Di mesin penguji (k6 terpasang):
   ```bash
   k6 run -e BASE_URL=https://staging.<domain> -e SESSIONS=/path/lt.csv loadtest/k6-pilot.js
   ```
4. Catat hasilnya **apa adanya** di log rilis: p95 per `kind`, error rate, serta spesifikasi server (CPU/RAM, PHP-FPM workers, MySQL). Bila ambang gagal, catat sebagai temuan dan jangan mengubah ambang supaya lulus.
5. Bersihkan:
   - `php artisan loadtest:prepare --revoke`
   - hapus berkas CSV di kedua mesin.

   Akun fiktif boleh tetap ada di staging; jangan pernah disalin ke production.

## Catatan
- Rate limit login/registrasi tidak diuji di sini, karena skenario memakai sesi yang sudah ada. Rate limit diuji lewat test Pest.
- Kuota atomik di bawah konkurensi (AC04) diuji lewat `tests/Concurrency` (multi-proses MySQL), bukan k6.
- Status per 2026-12-05: skrip dan data uji sudah siap. **Belum diukur**, karena staging belum tersedia (TBD hosting).
