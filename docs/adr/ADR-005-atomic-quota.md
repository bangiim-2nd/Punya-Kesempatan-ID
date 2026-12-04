# ADR-005: Kuota atomik setelah verifikasi

- Status: Proposed
- Tanggal: 2026-12-04
- Sumber: Blueprint Buka Jalan v1.1 §20

## Keputusan
Pending tidak memesan kuota; konfirmasi dengan row lock lab; waitlist & perubahan lab perlu persetujuan.

## Konsekuensi
_Isi saat direview._

## Pertanyaan terbuka
_Isi bila ada TBD terkait._

## Catatan 2026-12-05 (review QA E01)
- `uq_reg(user_id, program_id)` berarti peserta yang sudah `cancelled` **tidak bisa mendaftar ulang** di program yang sama. Perlu keputusan kebijakan pembatalan (§20): pertahankan, atau izinkan reaktivasi baris yang sama (`cancelled → pending_verification`), yang menuntut perubahan state machine §8.2.
- Kapasitas lab pada seed demo = 0 (TBD), sehingga konfirmasi jatuh ke waitlist sampai operator mengisi kapasitas. Ini sengaja: gagal aman.
