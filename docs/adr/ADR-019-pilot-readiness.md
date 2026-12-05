# ADR-019: Kesiapan pilot — Check-In, operasi admin lanjutan, berhenti langganan, penghapusan data

- Status: Proposed
- Tanggal: 2026-12-05
- Sumber: Blueprint v1.1 §8–§10, §12, §14, §15; D2 §A (Opportunity Check-In); ADR-013, ADR-015, ADR-016

## Keputusan

### Opportunity Check-In (asesmen sukarela)
- **Skema `checkin-2026-12`:** 4 pertanyaan dari D2 §A, yaitu kesempatan (5 jalur paspor), hambatan utama (8 pilihan), dukungan (maksimal 3 dari 8), dan satu langkah Januari (teks opsional ≤160, diperiksa `IdentifierDetector`).
  - Hanya pilihan tertutup, **tanpa** atribut sensitif (agama, politik, pendapatan, kesehatan, alamat).
  - Field di luar skema ditolak.
- **Siapa:** hanya pemilik registrasi `confirmed`/`waitlisted`; selain itu 404. Satu jawaban per registrasi per versi, bisa diperbarui.
- **Waktu:** `submitted_at` = kiriman pertama (tidak ditimpa), dan `updated_at` mencatat perubahan. KPI "Asesmen terisi" stabil per cut-off.
- **Opportunity Snapshot** di Laporan hanya menampilkan jumlah per pilihan. Teks bebas tidak pernah diagregasi atau ditampilkan.
  - Responden < ambang → seluruh snapshot disembunyikan.
  - Sel 1..min−1 disembunyikan. Untuk pilihan tunggal, bila hanya satu sel kecil, sel terkecil berikutnya ikut disembunyikan.
  - Agregat beberapa program disembunyikan bila tepat satu program memiliki responden kecil.

### Operasi admin lanjutan (§14)
- **Tindak lanjut** (petugas ter-scope): checkpoint D+7/30/90 dengan status "lewat tenggat", hambatan dari rencana aktif, dan status persetujuan kontak. Tanpa email.
  - PIC hanya petugas yang ber-scope pada lab tersebut.
  - Tenggat = jadwal D+N dari tanggal kegiatan (AC11), tidak diubah manual.
- **Registrasi** (program manager):
  - pembatalan dengan kode alasan, tidak terikat batas waktu peserta (`CancelRegistration byStaff`);
  - posisi waitlist ditampilkan; promosi manual hanya untuk program `published`;
  - ekspor CSV **tanpa email** (nama, lab, status, posisi, tanggal), aman dari formula injection, diaudit.
- **Paspor & progres** (program manager): status stempel dan rencana. Hanya **pencabutan** beralasan (`RevokeStamp`); tidak ada route "beri stempel" (AC07, diuji).
- **Agenda** (program manager): CRUD, dengan waktu WIB disimpan sebagai UTC. Status "usulan" tetap ditandai di portal.

### Berhenti pengingat satu klik (RFC 8058)
- Token `user_id.HMAC` memakai kunci turunan APP_KEY dengan label tujuan. Token ini **hanya** bisa menarik consent `follow_up`, tidak memberi akses akun, dan tidak kedaluwarsa. Rotasi APP_KEY membatalkan semua token.
- Email pengingat memuat `List-Unsubscribe` + `List-Unsubscribe-Post: List-Unsubscribe=One-Click` (`POST /api/unsubscribe?t=`) dan tautan footer ke `/berhenti-pengingat?t=`.
  - Membuka halaman (GET) **tidak** memproses apa pun, supaya pemindai email tidak memicu berhenti langganan.
  - Endpoint one-click tidak memakai pemeriksaan CSRF BFF, karena token adalah satu-satunya otorisasi dan aksinya terbatas.

### Penghapusan data
- Peserta mengajukan dari Paspor Saya dengan konfirmasi eksplisit. Hanya ada satu permintaan `pending` (idempoten).
- Super admin memproses di Akses & Privasi dengan **step-up MFA** sebagai **anonimisasi**, yang tidak dapat dibatalkan:
  - **Dihapus:** nama, email (diganti `deleted+<id>@invalid.local`), sandi, sesi portal & admin, token email, email outbox yang belum terkirim, dan teks bebas (rencana, catatan kemajuan, langkah Check-In).
  - **Dicabut:** semua consent aktif. Baris consent tetap disimpan (append-only, tanpa PII).
  - **Registrasi aktif** dibatalkan **tanpa email**, lalu waitlist dipromosikan.
  - **Dipertahankan sebagai data anonim:** kehadiran, stempel, verifikasi, dan jawaban pilihan Check-In. Tujuannya agar laporan dengan cut-off lampau tidak berubah surut (§15).
  - Akun staf ditolak; cabut semua role terlebih dahulu.
  - Audit: `user.anonymized` dan `deletion.rejected` (dengan kode alasan).
- **Belum tercakup:** salinan di backup tetap ada sampai melewati retensi backup (default 14 hari, ADR-018). Hal ini perlu dicantumkan di notice privasi.

## Pertanyaan terbuka
- Kebijakan retensi menyeluruh (TBD §20): kapan data peserta tidak aktif dianonimkan otomatis.
- Teks final notice privasi tentang hak penghapusan dan jeda backup.
- Isi pertanyaan Check-In final setelah uji dengan 10–15 penguji (D2: Prototype Testing 15–18 Des).
