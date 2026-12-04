# ADR-006: Aturan stempel

- Status: Proposed
- Tanggal: 2026-12-04
- Sumber: Blueprint Buka Jalan v1.1 §20

## Keputusan
Connect divalidasi fasilitator; Start independen; perubahan jalur menyimpan riwayat.

## Konsekuensi
_Isi saat direview._

## Pertanyaan terbuka
_Isi bila ada TBD terkait._

## Catatan 2026-12-05 (review QA E01)
- DB kini menolak stempel bersumber `attendance` tanpa `verified_by`.
- **Terbuka (putuskan di E05):** `uq_stamp(passport_id, mission_definition_id)` membuat stempel yang sudah di-revoke tidak bisa diterbitkan ulang tanpa menimpa jejak revoke. Opsi: unique hanya untuk baris aktif (generated column) + riwayat revoke sebagai baris tersendiri. Jika `rule_version` naik, tambahkan `mission_code` agar unique berlaku per kode misi.

## Keputusan 2026-12-05 (E05)
Penerbitan ulang setelah revoke: baris yang sama diaktifkan ulang HANYA dari bukti aktivitas baru, dan jejak pencabutan disimpan di `audit_logs` (`stamp.revoked`, `stamp.reawarded`). Lihat ADR-012.
