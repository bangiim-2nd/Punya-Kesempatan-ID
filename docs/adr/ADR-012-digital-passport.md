# ADR-012: Digital Passport, stempel, dan katalog peluang (E05)

- Status: Proposed
- Tanggal: 2026-12-05
- Sumber: Blueprint Buka Jalan v1.1 §2, §8.3, §12, §13; ADR-004, ADR-006; AC06, AC07, AC09, AC10, AC14

## Keputusan

### Akses
- Paspor hanya terlihat oleh pemilik dengan **registrasi confirmed** dan **paspor active**. Selain itu 404, termasuk untuk peserta waitlist, registrasi yang dibatalkan (paspor `closed`), dan pengguna lain (AC06).
- Endpoint: `GET /me/passports`, `GET /me/passports/{id}`, `GET /me/passports/{id}/missions`, dan `PUT /me/passports/{id}/path`.

### Stempel: hanya dari domain event setelah commit (AC07)
| Misi | Sumber | Event → listener | Catatan |
|---|---|---|---|
| Explore | Peserta menyimpan jalur sah | `PathSelected` | Sekali; ganti jalur → `path_history`, stempel tetap |
| Connect | Fasilitator ter-scope mengonfirmasi kehadiran (`RecordAttendance`, `confirm_connect`) | `AttendanceConfirmed` | `verified_by` wajib (aplikasi + CHECK DB); tidak butuh Explore |
| Start | Rencana valid tersimpan | `ActionPlanSaved` | Event dipicu E06; tidak butuh Explore/Connect |

- `StampIssuer` adalah satu-satunya jalur penerbitan. Ia idempoten berkat `uq_stamp`, dan tidak menerbitkan apa pun untuk paspor `closed`.
- **Tidak ada endpoint** bagi peserta atau admin untuk menyetel stempel. `RecordAttendance` dan `RevokeStamp` sudah tersedia sebagai action yang diaudit; endpoint HTTP-nya dibuat di Admin Center (E07, session staf + MFA).
- **Koreksi:** `RevokeStamp` hanya bisa dijalankan program manager program terkait atau super admin, dengan **kode alasan terstruktur** (tanpa free text) dan dicatat di `audit_logs`.
- **Penerbitan ulang setelah revoke** (menjawab pertanyaan terbuka ADR-006): stempel boleh terbit lagi hanya dari bukti aktivitas baru. Baris yang sama diaktifkan ulang dengan sumber baru, dan audit `stamp.reawarded` mencatatnya. Jejak pencabutan tetap ada di `audit_logs`.

### Progres (AC09)
- Stempel aktif / 3 dibulatkan menjadi **0/33/67/100**. Ini metrik aktivitas UI, **bukan VOP**; tanpa ranking dan tanpa data peserta lain. Data tersimpan di server, sehingga tetap ada setelah reload. Tidak ada fitur "reset demo".

### Katalog peluang (AC10)
- `GET /programs/{slug}/opportunities?category=` bersifat publik dan hanya menampilkan program published, peluang `published`, dan peluang yang tenggatnya belum lewat (tanggal WIB).
- `source_url`, syarat, biaya, tenggat, dan penyedia (beserta status verifikasinya) selalu dikirim. `pic` dan field internal tidak pernah dikirim.
- Seed demo berisi tiga lab program sendiri (sesuai contoh P2), dengan sumber menunjuk ke halaman program di portal. Tidak ada mitra atau URL karangan.

### Frontend
- Shell P2 memakai sidebar di desktop (≥1024px) dan bottom nav di mobile, dengan `aria-current` untuk halaman aktif.
- Halaman `/buka-jalan/paspor` (beranda), `/misi`, `/peluang`, dan `/saya` (koleksi stempel + akun).
- Semua halaman pribadi memakai PPR dengan `connection()`, noindex, dan no-store. Tautan sumber dibuka dengan `noopener noreferrer`.
- PathSelector memakai radio group native (keyboard) dan `aria-live`.

## Pertanyaan terbuka
- Definisi operasional "hadir" vs "selesai" untuk Connect (§8.2: login Zoom ≠ sesi selesai). Saat ini Connect boleh dari `attended` maupun `completed`.
- `session_key` per program/sesi akan ditetapkan bersama Admin Center (E07).
- Jalur Akses dan Proyek sosial belum memiliki lab pilot; UI menyatakan keterbatasan ini (§11).
