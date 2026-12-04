# ADR-008: Isolasi dari sistem politik

- Status: Accepted
- Tanggal: 2026-12-04 (diperinci 2026-12-05 dari review privacy E01)
- Sumber: Blueprint Buka Jalan v1.1 §1, §9, §16, AC16

## Keputusan
Data layanan Buka Jalan terisolasi dari sistem, basis data, dan aktivitas politik. Tidak ada SSO lintas organisasi pada MVP.

## Larangan konkret (dapat diuji untuk AC16)
1. Tidak ada kolom, enum, tag, atau segmentasi bernuansa politik: afiliasi, preferensi, keanggotaan partai, atau status pemilih. Hal ini dijaga oleh `check_guardrails.py` (BJ002) dan test kolom `users`.
2. Tidak ada ekspor, sinkronisasi, webhook, atau integrasi ke CRM kampanye, basis keanggotaan, maupun custom audience iklan.
3. Tidak ada pixel iklan atau analytics pihak ketiga di halaman pribadi (paspor, konfirmasi, verifikasi). Telemetry tanpa email, token, atau free text.
4. Layanan tidak mensyaratkan keanggotaan atau dukungan politik. Pernyataan ini tampil di halaman program, FAQ, dan `/tentang`.
5. Kehadiran, rencana, dan laporan peserta tidak dipakai untuk profiling atau penargetan politik. Laporan ke pihak mana pun hanya berupa agregat dengan small-cell suppression (§15).
6. Setiap integrasi atau penerima data baru wajib melalui review privacy (`bj-privacy-guard`) dan ADR baru.

## Konsekuensi
- Penyebutan penyelenggara (mis. "rancangan kegiatan PKS" di P1) adalah konten informasi, bukan dasar akses atau pemrosesan data. Identitas resmi penyelenggara dan pengendali data tetap TBD (§20).
- Sesi dialog publik dalam agenda tidak boleh menjadi kanal pengumpulan data peserta di luar alur layanan (issue log hanya ringkasan tanpa identitas, §10.1).

## Pertanyaan terbuka
- Siapa pengendali data resmi, dan apakah ada perjanjian pemrosesan data dengan penyelenggara?
