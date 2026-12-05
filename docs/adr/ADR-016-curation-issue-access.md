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

## Tindak lanjut review E07
- **Step-up MFA untuk semua perubahan role:** beri maupun cabut role wajib memasukkan kode MFA (TOTP atau kode pemulihan) super admin. Pola ini sama dengan reset MFA.
- **Break-glass:**
  - Super admin yang memberi role pembuka data peserta (`facilitator`, `follow_up_officer`, `program_manager`) ke **dirinya sendiri** wajib memilih alasan terstruktur.
  - Selain `role.assigned`, dicatat juga `role.break_glass` beserta `reason_code`.
  - Membuka halaman Akses & Privasi diaudit (`pii.viewed`, view `access`).
- **Reset MFA anti-TOFU:**
  - Reset juga mengosongkan sandi, mencabut semua sesi, dan mengirim undangan staf baru. Pendaftaran authenticator berikutnya jadi terikat pada bukti kepemilikan email.
  - Lockout MFA ikut dibersihkan.
- **Issue Log tetap per program (keputusan):** staf ber-scope lab dapat melihat isu seluruh programnya karena isi isu wajib bebas identitas. `IdentifierDetector` kini juga menangkap NIK/KK berkelompok (4-4-4-4 / 6-6-4), tetapi sengaja tidak menangkap tanggal + jam. Teks isu, catatan review, dan kode MFA tidak di-flash kembali ke sesi.
- **Catatan keputusan review** (tampil ke peserta) ikut diperiksa `IdentifierDetector`.
- **Kehadiran:**
  - Fasilitator tidak boleh mencatat kehadiran atau Connect untuk dirinya sendiri, dan barisnya disembunyikan dari roster.
  - Koreksi menjadi "tidak hadir" setelah Connect ditolak. Connect harus dicabut dulu lewat `RevokeStamp` oleh program manager, yang juga membuka kembali `connect_confirmed_at`.
  - Pemeriksaannya berjalan di bawah lock registrasi.
- **Review:** tab "Terverifikasi" menampilkan verifikasi yang berlaku, dengan aksi cabut beralasan terstruktur (AC08/AC12).
- **Program & Lab:**
  - Promosi waitlist hanya untuk program `published`.
  - Rilis link Zoom hanya berubah bila field `release_joining_info` dikirim.
