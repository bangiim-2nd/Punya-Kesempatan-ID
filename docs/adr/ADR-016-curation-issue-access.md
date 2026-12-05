# ADR-016: Opportunity Inventory, Issue & Action Log, Access & Privacy (E07-d)

- Status: Proposed
- Tanggal: 2026-12-05
- Sumber: Blueprint v1.1 §9, §10 (`opportunities`, `issue_logs`), §12 (`/admin/opportunities`, `/publish`), §14, AC10, AC13; ADR-009, ADR-014

## Keputusan

### Opportunity Inventory
- **Kurasi** dilakukan oleh `content_editor` (global atau program) dan `program_manager` (program).
- **Publish** hanya oleh `program_manager` program tersebut sebagai *reviewer* (§12 "authorized reviewer"). Editor konten tidak bisa menerbitkan karyanya sendiri.
- **Alur status:**
  - draft → in_review → published
  - in_review → draft
  - status apa pun → archived; archived → draft
  - draft → published langsung **ditolak**.
- **Validasi publish:**
  - sumber `https://` (wajib sejak draf);
  - syarat dan info biaya terisi;
  - tenggat belum lewat (tanggal WIB).

  Saat publish, `last_verified_at` diisi.
- Peluang yang sudah tayang lalu **diubah isinya** kembali ke `in_review` dan hilang dari katalog peserta sampai diterbitkan ulang.
- `pic` (kontak mitra) hanya untuk internal dan tidak diserialisasi ke API publik.
- Audit: `opportunity.created`, `opportunity.updated` (nama field), dan `opportunity.status_changed`.
- Manajemen `partners` belum ada di UI (`partner_id` opsional); menyusul bila mitra resmi sudah dikonfirmasi.

### Issue & Action Log
- Bisa diakses `program_manager`, `follow_up_officer`, dan `facilitator` pada program mereka (scope lab dipetakan ke programnya).
- Ringkasan isu dan tindakan **ditolak di server** bila memuat email, nomor HP Indonesia, atau deretan ≥10 digit (NIK/KK), lewat `IdentifierDetector`. Nama tidak bisa dideteksi dengan andal, jadi UI selalu menampilkan pengingat.
- PIC harus staf yang ber-scope di program yang sama. Daftar PIC hanya menampilkan nama.
- Audit hanya mencatat status, tanpa teks isu.

### Access & Privacy (hanya `super_admin` global)
- **Beri role** lewat `AssignStaffRole`, yang dipakai bersama `staff:invite`:
  - scope wajib menunjuk program atau lab yang ada;
  - matriks role × scope tetap dijaga CHECK constraint;
  - akun yang belum punya sandi menerima undangan lewat outbox;
  - audit `role.assigned` dengan aktor.
- **Cabut role:** berlaku pada request berikutnya. Bila staf tidak punya role tersisa, semua sesi admin miliknya dihapus. **Super admin terakhir tidak bisa dicabut.** Audit `role.revoked`.
- **Reset MFA (break-glass):**
  - hanya untuk staf lain, tidak untuk diri sendiri;
  - wajib **step-up** dengan kode MFA (TOTP atau kode pemulihan) milik super admin yang melakukannya, dibatasi 5 percobaan per 10 menit;
  - secret dan kode pemulihan target dihapus, sesi target dicabut;
  - target wajib mengaktifkan MFA lagi saat masuk;
  - audit `staff.mfa_reset`.

  Ini menggantikan usulan "dua super admin" untuk pilot. Aturan empat mata bisa ditambahkan setelah ada ≥2 super admin aktif.
- **Jejak audit:** 150 entri terbaru, dengan filter awalan aksi. Metadata yang tampil hanya kunci allowlist (tanpa email, token, atau teks bebas).
- **Permintaan penghapusan data:** belum ada alurnya. Menunggu kebijakan retensi (TBD §20, E08).

## Pertanyaan terbuka
- Aturan empat mata untuk reset MFA dan pemberian `super_admin`.
- Alur permintaan penghapusan/anonimisasi dan siklus backup (E08).
- Manajemen mitra (`partners`) beserta verifikasinya.
