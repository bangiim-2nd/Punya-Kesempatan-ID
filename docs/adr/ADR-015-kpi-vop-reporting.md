# ADR-015: Laporan KPI pilot & VOP (E07-c)

- Status: Proposed (definisi milestone VOP & ambang publikasi masih TBD §20)
- Tanggal: 2026-12-05
- Sumber: Blueprint v1.1 §15, §16, AC12, AC13; ADR-013, ADR-014

## Keputusan
- **Kohort dan denominator:** user unik dengan `attendance.status` `attended` atau `completed` pada program, yang dicatat sampai cut-off. Peserta yang hanya registrasi, hanya punya stempel, atau hanya menyimpan rencana tidak masuk denominator VOP.
- **Jangkar D+N:** `programs.starts_at` dihitung dari awal hari Asia/Jakarta. Akhir window dihitung sampai akhir hari WIB (D+7 = 26 Des 2026 23:59 WIB untuk kegiatan 19 Des 2026). Program tanpa tanggal kegiatan tidak menghasilkan indikator D+N, dan laporan menyebutkannya.
- **Indikator §15:**
  - Hadir.
  - Asesmen terisi (`assessments` per registrasi).
  - Sesi selesai (`completed`).
  - Action Plan (rencana tersimpan apa pun versinya).
  - Langkah pertama D+7: laporan `self_reported_done` dalam [D+0, D+7]. Jumlah yang **terverifikasi ditampilkan terpisah**.
  - VOP D+30.
- **VOP D+30 (asumsi default sampai disepakati):** `COUNT(DISTINCT user_id)` peserta hadir yang memiliki laporan `self_reported_done` dengan:
  - dikirim dalam [D+0, D+30] WIB;
  - punya keputusan `verified` sampai cut-off;
  - **tanpa** keputusan `revoked` sesudahnya sampai cut-off (verifications append-only). Laporan yang dicabut lalu diverifikasi ulang dihitung.

  Window bisa diatur lewat `BJ_VOP_WINDOW_DAYS`. Jenis bukti lain (kelas selesai sebagai milestone layanan, rujukan ditindaklanjuti) belum dimasukkan dan menunggu definisi milestone (TBD).
- **Cut-off:** dipilih per tanggal (akhir hari WIB) dan tidak boleh melewati saat ini. Semua kejadian maupun verifikasi sesudah cut-off diabaikan, sehingga laporan bisa direproduksi. Cut-off dan denominator selalu ditampilkan.
- **Lintas program:** user dideduplikasi, sedangkan window D+N tetap dihitung per program. Himpunan `user_id` hanya dipakai di memori untuk deduplikasi dan tidak pernah dikirim ke UI atau ekspor.
- **Ambang publikasi:** nilai 1 sampai `BJ_REPORT_MIN_CELL − 1` (default 5) disembunyikan sebagai `<5`. Persen hanya ditampilkan bila pembilang dan denominator lolos ambang. Tidak ada drill-down per lab atau per orang di laporan.
- **Akses:**
  - `super_admin` dan `research_viewer` global: semua program.
  - `program_manager` dan `research_viewer` ber-scope program: program tersebut.
  - Role lain mendapat 403. Program di luar scope mendapat 404.
- **Ekspor:** CSV berisi agregat yang sama, dengan supresi yang sama, catatan "bukan representasi seluruh generasi", dan `Cache-Control: no-store`. Dibatasi 10 kali per menit dan diaudit (`report.exported`). Tidak ada ekspor data pribadi.
- **Target D2** ditampilkan sebagai "ilustratif", bukan hasil aktual. Program berlabel demo memunculkan peringatan.

## Konsekuensi
- AC12 diuji di `tests/Feature/Admin/ReportTest.php`: dedup, revoked, re-verify, needs_revision, absent, rencana saja, batas window WIB, cut-off, dan lintas program. Kontrol negatif: menghapus pengecualian `revoked` membuat 2 test gagal.
- Query dijalankan per program (ukuran pilot: ratusan peserta). Untuk skala lebih besar, pertimbangkan tabel snapshot laporan.

## Pertanyaan terbuka
- Definisi milestone VOP final serta jenis bukti yang diterima.
- Ambang publikasi final, misalnya untuk laporan eksternal.
- Re-autentikasi (MFA ulang) sebelum ekspor.

## Tindak lanjut review E07
- **Waktu kejadian stabil:**
  - `attendance.first_attended_at`, `completed_at`, dan `connect_confirmed_at` tidak pernah ditimpa. `recorded_at` hanya berubah bila status berubah.
  - Kohort memakai `first_attended_at ≤ cut-off`, dan "Sesi selesai" memakai `completed_at ≤ cut-off`.
  - Hasilnya, laporan dengan cut-off lampau tidak berubah karena konfirmasi Connect atau pencatatan ulang sesudahnya.
- **Anti-differencing:**
  - Supresi komplementer: nilai disembunyikan bila (hadir − nilai) atau (langkah pertama − terverifikasi) jatuh di 1..min−1.
  - Agregat beberapa program menyembunyikan metrik bila **tepat satu** program memiliki sel kecil.
  - Untuk peran agregat-saja (`research_viewer`, `super_admin`, atau PM yang tidak memegang semua program terpilih), cut-off dibulatkan ke **akhir bulan yang sudah lewat**. Program manager yang memegang program tersebut (sudah melihat data operasional) tetap bebas memilih tanggal.
- **Ambang:** `BJ_REPORT_MIN_CELL` di-clamp minimal 5.
- **Audit ekspor:** mencatat `cutoff` dan jumlah program.
- **Sisa risiko:** program manager yang membandingkan laporan harian dengan data operasionalnya sendiri tidak dicegah, karena mereka memang berwenang melihat data tersebut. Pembulatan atau noise untuk laporan eksternal masih TBD.
