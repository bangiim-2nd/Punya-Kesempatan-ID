# PUNYA KESEMPATAN SAMA
## System Architecture Blueprint — Buka Jalan

**Domain:** `punyakesempatan.id`
**Gagasan / payung:** Punya Kesempatan Sama
**Produk tunggal dalam cakupan:** Buka Jalan
**Program:** Buka Jalan 00 — Online Opportunity Lab
**Tagline:** #PunyaKesempatanSama
**Desember Edition:** What's Your Next Step?
**Pengalaman:** Discover → Explore → Connect → Start
**Hasil yang diuji:** Personal Action Plan 2027
**Versi:** 1.1 — Revisi fokus produk tunggal
**Tanggal:** 4 Desember 2026
**Audiens:** Product Owner, UI/UX Designer, Software Architect, Developer, QA, dan Operator.

> Salinan sumber kebenaran untuk skill `buka-jalan-builder`. Jika ada versi blueprint baru, ganti file ini.

---

## 1. Dasar dokumen dan batasan

Sumber primer adalah dua prototipe HTML yang diperiksa secara statis, termasuk markup, formulir, CSS dan JavaScript:

- **[P1] `buka_jalan_landing_page.html`**: halaman publik program, pilihan lab, agenda, FAQ, simulasi registrasi dan ringkasan.
- **[P2] `paspor_buka_jalan.html`**: dashboard peserta, misi, peluang, stempel dan My Next Step.
- **[D1] `BUKA_JALAN_2027.pdf`**, khususnya halaman 9–11: Finder, Skill, Connect, Impact, Tracker dan validasi MVP 90 hari.
- **[D2] `BUKA_JALAN_00_Online_Lab_Desember_2026.docx`**, halaman 1–6: operasional pilot, asesmen, follow-up, KPI dan privasi.
- **[U] Keputusan pemilik produk:** domain `punyakesempatan.id`, gagasan/payung Punya Kesempatan Sama, produk tunggal Buka Jalan. Struktur edisi, pengalaman, dan hasil mengikuti diagram arahan pemilik produk.

Label **AS-IS** berarti ditemukan pada prototipe; **TARGET** berarti desain produksi yang diusulkan, bukan fitur yang telah tersedia; **TBD** membutuhkan keputusan pemilik produk. Dokumen ini tidak mengklaim telah mengimplementasikan, menjalankan, atau menguji aplikasi produksi. Jadwal, mitra, biaya dan kuota belum dikonfirmasi. Layanan harus terbuka tanpa syarat keanggotaan atau dukungan politik; data layanan tidak boleh dipakai untuk profil atau penargetan politik.

## 2. Product architecture

```mermaid
flowchart TD
    U[Gagasan: Punya Kesempatan Sama] --> B[Produk: Buka Jalan]
    B --> L[Desember Edition: What is Your Next Step?]
    L --> J[Discover - Explore - Connect - Start]
    J --> R[Personal Action Plan 2027]
    B --> P[Digital Passport]
    B --> O[Opportunity Hub]
    B --> A[Management Console]
    B --> M[Modul jangka panjang]
    M --> M1[Finder]
    M --> M2[Skill]
    M --> M3[Connect]
    M --> M4[Impact]
    M --> M5[Tracker]
```

**Batas arsitektur:** hanya Buka Jalan. Punya Kesempatan Sama adalah gagasan/payung komunikasi, bukan platform multi-produk. Tidak ada product registry, product switching, product-level tenancy, atau pengembangan produk lain. Multi-program berarti beberapa kegiatan dalam Buka Jalan saja.

**Tujuan produk:** mempermudah akses terhadap peluang dan pendampingan serta mencatat tindakan nyata. North Star Metric: Verified Opportunity Progress (VOP). Paspor adalah alat pencatatan perjalanan, bukan syarat mendapatkan layanan atau bukti kompetensi.

## 3. Audit prototipe AS-IS

| ID | Sumber | Perilaku yang tersedia | Kesenjangan produksi |
|---|---|---|---|
| UI-01 | P1 `#tentang`, `#lab`, `#agenda`, `#faq` | Konten statis, navigasi anchor | CMS, publish workflow, status kegiatan |
| UI-02 | P1 `[data-lab]` | Memilih lab, mengisi select, scroll ke form | Lab dinamis, kapasitas, status tersedia |
| UI-03 | P1 `#reg-form` | Validasi browser, ringkasan nama/email/lab | API, verifikasi email, kuota, persetujuan nyata |
| UI-04 | P1 `#reset` | Menghapus isian/ringkasan lokal | Pembatalan registrasi yang terautorisasi |
| UI-05 | P2 `home` | Progres 0–3, pilihan Karier/Skill/Usaha | Data akun dan paspor dari server |
| UI-06 | P2 `missions`, `#path` | Explore, Connect, Start; lima pilihan jalur | Validasi server, aturan stempel |
| UI-07 | P2 `opportunities` | Tiga kartu hard-coded; filter Semua/Karier/Skill/Usaha | Katalog terkurasi, detail syarat dan rujukan |
| UI-08 | P2 `passport`, `#plan-form` | Simpan satu rencana lokal, otomatis Starter | Persistensi, revisi, tindak lanjut |
| UI-09 | P2 `#step-done`, `#copy-plan` | Laporan sendiri dan salin teks | Riwayat, validasi hasil; salin tetap lokal |
| UI-10 | P2 Give One, Get One | Penjelasan konsep saja | Moderasi dan persetujuan dua pihak |
| UI-11 | P2 `[data-reset]` | Reset seluruh state demo | Penghapusan data resmi tidak sama dengan reset UI |

Kedua HTML tidak memiliki backend, login, database, komunikasi antarhalaman, atau integrasi Zoom nyata. Landing tidak menciptakan akun atau tiket. Paspor menyimpan state JavaScript sementara melalui `fresh()`, bukan localStorage; reload menghapus data. Navigasi tab menggunakan `show()`; `update()` menghitung stempel dan progress; `renderOpp()` memfilter contoh; `renderPlan()` merender rencana. Tombol Connect demo hanya mensyaratkan Explore, bukan kehadiran. Start dapat diperoleh tanpa Explore/Connect; pilihan jalur dapat berubah setelah stempel diperoleh. Perbedaan ini harus diputuskan secara eksplisit, bukan dianggap aturan bisnis tervalidasi.

## 4. Scope dan prioritas

| Prioritas | Komponen |
|---|---|
| P0 / MVP | Portal, halaman program, registrasi satu lab, verifikasi email, kuota, akses paspor, katalog minimum, pilihan jalur, tiga stempel, My Next Step, self-report, validasi fasilitator, dashboard operasional |
| P0 / Operasional pilot (D2) | Opportunity Check-In sederhana, attendance, pencatatan isu dan tindak lanjut, D+7/30/90, laporan agregat |
| P1 | Give One Get One dengan moderasi (pilot dapat memakai form terbatas), referral, notifikasi lanjutan, CMS lengkap, multi-program |
| P2 | Impact, katalog regional, mentor scheduling, replikasi wilayah, PWA installable bila diperlukan |
| Di luar MVP | Marketplace kerja penuh, chat publik, leaderboard, AI matching, aplikasi native, SSO lintas organisasi |

## 5. Arsitektur teknis TARGET

Rekomendasi: **modular monolith, API-first**, bukan microservices. Untuk pilot dengan waktu terbatas, satu backend Laravel dan satu frontend Next.js untuk portal + paspor; admin menggunakan Laravel React/Inertia. Pilihan ini adalah usulan, bukan isi prototipe. Versi dependensi dikunci setelah uji kompatibilitas dan audit keamanan; target awal Laravel 13/PHP 8.4, MySQL 8, Next.js/React/TypeScript/Tailwind. Redis opsional untuk queue/cache; database queue cukup untuk pilot bila worker andal.

```mermaid
flowchart LR
    G[Pengunjung atau peserta] --> W[Next.js Portal dan Paspor]
    S[Staf] --> A[Admin React Inertia]
    W --> B[BFF same origin]
    B --> L[Laravel Application]
    A --> L
    L --> D[(MySQL)]
    L --> Q[Queue dan Scheduler]
    Q --> E[Email provider]
    L --> O[(Private object storage opsional)]
    L --> Z[Zoom link atau adapter opsional]
```

- Backend menjadi sumber kebenaran registrasi, hak akses, stempel, dan verifikasi. UI tidak menentukan hasil akhir.
- BFF pada origin portal menggunakan session cookie opaque `HttpOnly`, `Secure`, `SameSite=Lax`; token internal jika diperlukan hanya di server, jangan localStorage. BFF meneruskan identitas terautentikasi melalui mekanisme service/session yang diverifikasi backend; tidak mempercayai header identitas dari browser. Pilihan implementasi kontrak BFF harus dibuktikan dengan integration test sebelum go-live. Admin memakai session Laravel terpisah dengan MFA staf. CSRF untuk operasi mutasi berbasis cookie.
- Tidak perlu auth server terpisah untuk MVP. Jika kelak OIDC diperlukan, lakukan ADR baru, persetujuan pengguna, dan isolasi data; jangan otomatis menghubungkan SSO organisasi lain.
- Email untuk verifikasi dan konfirmasi; Zoom link diinput admin setelah terkonfirmasi. Jangan mengasumsikan Zoom API, WhatsApp API, atau integrasi layanan pemerintah tersedia.

## 6. Domain, routing dan navigasi

| Route TARGET | Akses | Sumber |
|---|---|---|
| `/` | Publik | U/P1, landing utama Buka Jalan dengan gagasan Punya Kesempatan Sama |
| `/tentang` | Publik | U |
| `/buka-jalan` | Publik | TARGET, redirect permanen ke `/` untuk menghindari duplikasi konten |
| `/buka-jalan/00` | Publik | P1, anchor tentang/lab/agenda/registrasi/faq |
| `/buka-jalan/00/konfirmasi` | Sesi registrasi | P1 ringkasan, produksi baru |
| `/masuk`, `/verifikasi-email` | Publik, token terbatas | TARGET |
| `/buka-jalan/paspor` | Peserta terkonfirmasi | P2 home |
| `/buka-jalan/paspor/misi` | Peserta | P2 missions |
| `/buka-jalan/paspor/peluang` | Peserta | P2 opportunities |
| `/buka-jalan/paspor/saya` | Peserta | P2 passport |
| `/buka-jalan/paspor/tindak-lanjut` | Peserta | D2 |
| `/privasi`, `/bantuan` | Publik | P1/P2 |
| `admin.punyakesempatan.id` | Staf | TARGET |
| `api.punyakesempatan.id/api/v1` | BFF/service terautentikasi | TARGET |

`punyakesempatan.id` adalah domain yang dipilih user, bukan hasil verifikasi DNS. Untuk MVP paspor menggunakan subdirectory agar autentikasi lebih sederhana; `app.` dan `auth.` dapat dipertimbangkan kemudian. Public pages SEO, canonical, sitemap hanya konten publik; halaman pribadi noindex, no-store dan tetap dilindungi autentikasi.

## 7. Modul backend dan kepemilikan data

| Modul | Tanggung jawab |
|---|---|
| Identity & Privacy | Akun, email verification, sessions, consent, penghapusan |
| Catalog & CMS | Program Buka Jalan, agenda, lab, FAQ, publikasi |
| Registration | Registrasi, kuota, waitlist, cancellation |
| Participation | Check-in, attendance, fasilitator assignment |
| Passport | Paspor personal per program, jalur, ringkasan stempel |
| Mission | Definisi dan penerbitan stempel yang idempoten |
| Opportunity | Katalog terverifikasi dan rujukan |
| Action Plan | Rencana tujuh hari, revisi, self-report |
| Follow-up & Verification | D+7/30/90, verifikasi, catatan isu dan PIC |
| Matching (P1) | Give One Get One, kurasi, persetujuan dua pihak |
| Reporting | KPI agregat dan laporan pilot |
| Notification & Audit | Email, retry, audit event dan akses administratif |

Masing-masing modul memiliki service/use case dan policy sendiri. Reporting membaca proyeksi data, tidak mengubah status bisnis. Penerbitan stempel berasal dari domain event yang diproses setelah transaksi commit; unique constraint mencegah penggandaan.

## 8. Alur utama

### 8.1 Registrasi ke Digital Passport

```mermaid
sequenceDiagram
    actor P as Peserta
    participant W as Portal
    participant B as Laravel
    participant D as MySQL
    participant E as Email
    P->>W: Pilih satu lab dan kirim formulir
    W->>B: Registrasi + persetujuan
    B->>D: Simpan pending verification
    B-->>E: Kirim verifikasi sekali pakai
    E-->>P: Link verifikasi
    P->>B: Verifikasi email
    B->>D: Lock kuota dan cek duplikasi
    alt Kuota tersedia dan syarat terpenuhi
        B->>D: Confirm registration dan buat paspor
        B-->>E: Konfirmasi resmi
    else Kuota penuh
        B->>D: Waitlist
        B-->>E: Pemberitahuan status
    end
    P->>W: Masuk dan buka paspor
```

Aturan: event harus published dan registration open; pilih tepat satu lab dalam program yang sama; email dinormalisasi dan diverifikasi; akun lama tidak boleh diambil alih oleh pendaftaran anonim. Satu registrasi per user/program. Pending verification tidak memesan kuota; setelah verifikasi gunakan transaksi dan row lock pada lab untuk menghitung kapasitas secara atomik. Waitlist tidak membuka akses event/paspor program sampai terkonfirmasi; jika perlu akses layanan umum, sediakan jalur terpisah tanpa syarat event. Perubahan lab atomik dan tunduk kapasitas. Link Zoom hanya untuk peserta berhak setelah operator mengumumkan. Pembatalan melepaskan tempat dan promosi waitlist melalui proses idempoten. Status resmi dikirim setelah transaksi berhasil.

### 8.2 State machine registrasi

```mermaid
stateDiagram-v2
    [*] --> pending_verification
    pending_verification --> confirmed: email verified and capacity available
    pending_verification --> waitlisted: email verified and full
    pending_verification --> expired: token deadline
    waitlisted --> confirmed: slot allocated
    pending_verification --> cancelled
    waitlisted --> cancelled
    confirmed --> cancelled
```

Kehadiran disimpan terpisah dari status registrasi (`not_recorded`, `attended`, `completed`, `absent`). Sesi selesai harus dicatat dengan definisi operasional yang disepakati; jangan menyamakan login Zoom dengan penyelesaian sesi.

### 8.3 Paspor dan aturan stempel

| Misi | AS-IS P2 | TARGET aturan produksi | Stempel |
|---|---|---|---|
| Explore | Pilih jalur lalu klik simulasi | Peserta menyimpan pilihan jalur sah; perubahan jalur dicatat, bukan menghapus riwayat | Explorer |
| Connect | Klik setelah Explore selesai | Fasilitator berwenang mengonfirmasi aktivitas layanan yang relevan; tidak dapat diklaim sendiri | Connector |
| Start | Simpan rencana, tanpa prasyarat misi lain | Rencana valid tersimpan; tidak menunggu Connect agar peserta bebas mulai | Starter |

Usulan: Explore/Connect/Start tidak menjadi syarat akses layanan; stempel Connect dapat terbit dari kehadiran terverifikasi meski Explore belum selesai. Progres paspor = jumlah stempel aktif / 3, dibulatkan untuk tampilan (0%, 33%, 67%, 100%). Ini metrik aktivitas UI, **bukan VOP**. Tidak ada ranking peserta. Stempel tidak menjamin pekerjaan. Koreksi stempel melalui revoke beralasan dan audit, bukan menghapus jejak.

### 8.4 My Next Step dan follow-up

```mermaid
flowchart TD
    A[Rencana tersimpan] --> B[Belum dimulai]
    B --> C[Sedang berjalan]
    C --> D[Terkendala]
    D --> C
    B --> E[Selesai menurut peserta]
    C --> E
    E --> F[Review fasilitator atau petugas]
    F -->|Bukti cukup| G[Terverifikasi]
    F -->|Perlu klarifikasi| H[Perlu perbaikan]
    H --> C
```

P2 hanya memiliki checkbox self-report dan satu rencana. TARGET menyimpan versi rencana; revisi substansial menutup versi sebelumnya dan tidak mewariskan hasil verifikasi. `goal` dan `action` wajib; `barrier` dan `due_date` opsional. Target tujuh hari dianjurkan, bukan pemaksaan; validasi tanggal kalender, timezone WIB. Tambahkan `support_needed` opsional sesuai D2 (tidak ada di P2). Bukti dapat berupa catatan konfirmasi fasilitator, rujukan yang selesai, atau dokumen seperlunya; jangan meminta CV/KTP untuk fungsi paspor dasar. Follow-up sukarela D+7/30/90 dihitung dari tanggal kegiatan aktual, tidak hard-code tanggal demo. Untuk jadwal usulan 19 Des: 26 Des 2026, 18 Jan 2027, 19 Mar 2027.

### 8.5 Give One, Get One (P1)

Permintaan atau tawaran bantuan → moderasi → kandidat pasangan → consent kedua pihak → fasilitasi → evaluasi. Tidak ada kontak publik, direct messaging terbuka atau pencocokan otomatis berdasarkan atribut sensitif. Jika salah satu menolak, proses berhenti. Pilot dapat menggunakan formulir privat dan petugas, tanpa membangun matching engine.

## 9. RBAC dan batas akses

| Role | Hak utama | Pembatasan |
|---|---|---|
| Guest | Baca konten, registrasi | Tidak melihat data peserta |
| Participant | Paspor dan rencana milik sendiri, katalog, follow-up | Tidak mengesahkan stempel Connect atau VOP |
| Facilitator | Peserta yang ditugaskan pada lab, verifikasi aktivitas | Tidak mengakses lab lain atau seluruh data kontak |
| Follow-up Officer | Kasus yang ditugaskan, review progres | Akses sesuai program dan assignment |
| Program Manager | Program, lab, kuota, penugasan, laporan | Tidak otomatis akses program lain |
| Content Editor | CMS dan peluang | Tidak mengakses data pribadi peserta |
| Super Admin | Konfigurasi, role, audit | Akses data pribadi dibatasi kebutuhan; break-glass tercatat |
| Research Viewer | Laporan agregat | Tidak melihat identitas atau free text mentah |

Policy server wajib memeriksa role + scope program/lab + ownership. Deny by default. Wilayah dan partner role dapat ditambah kemudian, tidak otomatis memperoleh data peserta. Pisahkan operator layanan dari aktivitas politik, database keanggotaan, campaign CRM dan audience advertising. Jangan menyimpan preferensi politik atau membuat segmentasi politik.

## 10. Rancangan data (logical ERD)

```mermaid
erDiagram
    PRODUCTS ||--o{ PROGRAMS : contains
    PROGRAMS ||--o{ LABS : offers
    PROGRAMS ||--o{ AGENDA_ITEMS : schedules
    USERS ||--o{ REGISTRATIONS : submits
    LABS ||--o{ REGISTRATIONS : selected
    PROGRAMS ||--o{ REGISTRATIONS : receives
    REGISTRATIONS ||--o| PASSPORTS : provisions
    REGISTRATIONS ||--o{ ATTENDANCE : records
    PASSPORTS ||--o{ PASSPORT_STAMPS : earns
    MISSION_DEFINITIONS ||--o{ PASSPORT_STAMPS : defines
    PASSPORTS ||--o{ ACTION_PLANS : owns
    ACTION_PLANS ||--o{ PROGRESS_UPDATES : receives
    PROGRESS_UPDATES ||--o{ VERIFICATIONS : reviews
    PASSPORTS ||--o{ FOLLOW_UPS : schedules
    USERS ||--o{ CONSENTS : grants
    PROGRAMS ||--o{ OPPORTUNITIES : curates
    PARTNERS ||--o{ OPPORTUNITIES : provides
    REGISTRATIONS ||--o{ ASSESSMENTS : answers
```

### 10.1 Kamus tabel inti

Semua ID publik menggunakan UUID/ULID; timestamp UTC, tampilan Asia/Jakarta. Gunakan foreign key, indeks dan transaksi. Data kontak dibatasi dan tidak masuk analytics mentah.

| Tabel | Kolom penting dan constraint |
|---|---|
| `users` | id, name varchar(60), email varchar(120), normalized_email unique, email_verified_at, status |
| `products` | id, slug unique, name, status; seed `buka-jalan` |
| `programs` | id, product_id, slug, title, starts_at, ends_at, timezone, status, registration_opens_at, registration_closes_at; unique(product_id,slug) |
| `labs` | id, program_id, code career/skill/creator, title, output, capacity, status; unique(program_id,code) |
| `agenda_items` | id, program_id, title, starts_at, duration_minutes, confirmation_status, sort_order |
| `registrations` | id, user_id, program_id, lab_id, status, confirmed_at, cancelled_at; unique(user_id,program_id), index(lab_id,status), composite FK lab/program |
| `attendance` | id, registration_id, session_key, status, recorded_by, recorded_at; unique(registration_id,session_key) |
| `passports` | id, registration_id unique, selected_path, path_updated_at, status |
| `path_history` | id, passport_id, previous_path, new_path, changed_at |
| `mission_definitions` | id, product_id, code, stamp_label, rule_version; unique(product_id,code,rule_version) |
| `passport_stamps` | id, passport_id, mission_definition_id, awarded_at, source_type, source_id, verified_by nullable, revoked_at, reason; unique(passport_id,mission_definition_id) |
| `action_plans` | id, passport_id, version, goal varchar(120), barrier varchar(240) nullable, action varchar(240), due_date nullable, support_needed nullable, status, supersedes_id nullable; unique(passport_id,version) |
| `progress_updates` | id, action_plan_id, reporter_id, reported_status, note, submitted_at, evidence_ref nullable |
| `verifications` | id, progress_update_id, reviewer_id, decision, reason, verified_at; append-only review history |
| `follow_ups` | id, passport_id, checkpoint_days (7/30/90), due_at, status, assigned_to, completed_at; unique(passport_id,checkpoint_days) |
| `partners` | id, name, official_url, verification_status, verified_at, reviewer_id |
| `opportunities` | id, program_id, partner_id nullable, category, title, description, output, eligibility, cost_info, quota nullable, location, deadline, source_url, pic, status, last_verified_at |
| `assessments` | id, registration_id, schema_version, answers_json, submitted_at; versioned questions and allowed answers |
| `consents` | id, user_id, purpose, policy_version, granted_at, withdrawn_at; append-only events or versioned records |
| `role_assignments` | id, user_id, role, scope_type, scope_id; enforce allowed scope combinations |
| `issue_logs` | id, program_id, issue_summary, proposed_action, owner_id, due_at, status; redact identifiable details |
| `notification_outbox` | id, event_key unique, recipient_id, channel, template, status, attempts, next_attempt_at |
| `audit_logs` | id, actor_id, action, resource_type, resource_id, timestamp, request_id, safe_metadata |

Tambahan P1: `referrals`, `help_requests`, `help_matches`, `match_consents`, `cms_pages`, `media_assets`. Tidak perlu tabel baru per event. Simpan hanya satu versi rencana aktif dengan transaksi locking pada passport; riwayat tetap dapat dibaca. Pada pilot, satu paspor per registrasi; tampilan lintas program kelak merupakan agregasi akun, bukan duplikasi data identitas.

## 11. Kontrak field prototype ke API

| Prototype | Payload TARGET | Validasi |
|---|---|---|
| P1 `name` | name | required, trim, 1–60 karakter |
| P1 `email` | email | required, format email, max 120, verified untuk konfirmasi |
| P1 `lab-select` | lab_code | career/skill/creator dan tersedia pada program |
| P1 `agree` | consent | Checkbox demo diganti notice dan persetujuan sesuai tujuan; tidak otomatis dianggap consent produksi |
| P2 `path` | selected_path | career, skill, business, access, social_project |
| P2 `goal` | goal | required, trim, max 120 |
| P2 `barrier` | barrier | nullable, max 240 |
| P2 `action` | action | required, trim, max 240 |
| P2 `due` | due_date | nullable, YYYY-MM-DD |
| P2 `step-done` | reported_status | self_reported_done atau in_progress; bukan verified |
| D2 (tambahan) | support_needed | nullable, max 240 (usulan) |

Mapping `creator` adalah kode lab, sedangkan `business` adalah kode jalur Usaha. Jalur Akses/Proyek sosial ada dalam select P2, tetapi belum tersedia sebagai lab pilot. UI harus menyatakan keterbatasan ini.

## 12. REST API v1 (draft kontrak)

Base `/api/v1`. JSON, pagination untuk daftar, API Resource, server validation, rate limit dan request ID. Endpoint browser melalui BFF same-origin. Kontrak berikut belum OpenAPI tervalidasi.

| Method | Endpoint | Otorisasi / tujuan |
|---|---|---|
| GET | `/products/{slug}` | Publik |
| GET | `/programs/{slug}` | Publik, hanya published |
| GET | `/programs/{slug}/labs` | Publik, kapasitas informatif |
| GET | `/programs/{slug}/agenda` | Publik, jadwal yang boleh ditampilkan |
| POST | `/programs/{slug}/registrations` | Guest, throttle, idempotency |
| POST | `/auth/verify-email` | Token sekali pakai, kedaluwarsa |
| POST | `/auth/login` | Mekanisme email link atau password TBD |
| POST | `/auth/logout` | Sesi aktif, revoke |
| GET | `/me/registrations` | Owner |
| POST | `/me/registrations/{id}/cancel` | Owner, kebijakan pembatalan |
| GET | `/me/passports/{id}` | Owner, confirmed |
| PUT | `/me/passports/{id}/path` | Owner; Explore event |
| GET | `/me/passports/{id}/missions` | Owner |
| GET | `/programs/{slug}/opportunities?category=career` | Katalog published, field publik |
| POST | `/me/passports/{id}/action-plans` | Owner, buat versi baru |
| GET | `/me/passports/{id}/action-plans` | Owner |
| POST | `/me/action-plans/{id}/progress` | Owner, self-report |
| GET | `/me/passports/{id}/follow-ups` | Owner |
| POST | `/me/follow-ups/{id}/responses` | Owner, sukarela |
| POST | `/me/registrations/{id}/assessments` | Owner, sukarela |
| GET | `/me/registrations/{id}/joining-info` | Owner, confirmed, link released |
| POST | `/admin/programs` | Program manager / super admin sesuai scope |
| PATCH | `/admin/programs/{id}` | Manager scoped |
| POST | `/admin/programs/{id}/labs` | Manager scoped |
| POST | `/admin/registrations/{id}/attendance` | Facilitator assigned |
| POST | `/admin/progress/{id}/verification` | Officer assigned, audit |
| POST | `/admin/opportunities` | Authorized editor |
| POST | `/admin/opportunities/{id}/publish` | Authorized reviewer, validasi |
| GET | `/admin/programs/{id}/metrics` | Manager / aggregate viewer |
| POST | `/me/privacy/requests` | Owner, deletion/access request |

Contoh request registrasi (data fiktif):

```json
{
  "name": "Peserta Contoh",
  "email": "peserta@example.com",
  "lab_code": "career",
  "privacy_notice_version": "1.0",
  "service_consent": true,
  "follow_up_opt_in": false
}
```

Respons publik `202 Accepted` generik agar tidak membocorkan akun yang sudah ada. `201 Created` untuk rencana baru setelah transaksi berhasil. `401` sesi tidak sah, `403` scope tidak diizinkan, `404` resource tidak dapat diakses bila perlu menyembunyikan keberadaan, `409` konflik state/kuota, `422` input invalid, `429` rate limit. Contoh error:

```json
{"error":{"code":"INVALID_LAB","message":"Pilihan lab tidak tersedia.","fields":{"lab_code":["Pilih lab yang tersedia."]},"request_id":"example-request"}}
```

Jangan mengirim status HTTP sukses sebelum persistensi selesai. Endpoint admin tidak menyediakan mutation stempel bebas; stempel diterbitkan berdasarkan aktivitas tervalidasi. Semua retry mutasi kritis memakai idempotency key yang dibatasi actor, route dan payload hash.

## 13. Frontend component architecture

Pertahankan desain P1/P2, bukan menyalin JavaScript simulasi sebagai business logic produksi.

- Design tokens asli: `ink #181e25`, `muted #606972`, `orange #ec6b2e`, `deep #a63c0d`, `cream #f7f4ee`, `paper #ffffff`, `line #e6e2db`, `green #176f55`, `blue #255eae`, `purple #7552a8` (P1). Font stack Inter, Plus Jakarta Sans, system UI. Radius utama 20px. Gunakan warna teks yang memenuhi kontras.
- Public: `BrandHeader`, `ProgramHero`, `EventFacts`, `LabCard`, `AgendaTimeline`, `RegistrationForm`, `RegistrationStatus`, `FAQ`, `Footer`.
- Passport: `PassportShell`, `Sidebar`, `MobileBottomNav`, `ProgressCard`, `PathSelector`, `MissionCard`, `StampCollection`, `OpportunityFilters`, `OpportunityCard`, `NextStepForm`, `ProgressSummary`, `FollowUpForm`, `Toast`.
- Responsive: P1 breakpoint 900/640px; P2 950/650px; sidebar desktop dan bottom navigation mobile. Gunakan token breakpoint yang konsisten setelah review visual.
- Form memiliki loading, empty, error, disabled dan retry state; error inline, focus management, aria-live, keyboard navigation, reduced motion. Jangan hilangkan label demo sampai fungsi produksi dan program siap.
- Optimalkan gambar embedded base64 P1 menjadi aset terpisah terkompresi; konfirmasi hak penggunaan gambar. Data pribadi tidak di-cache service worker. PWA offline hanya untuk aset statis publik; submit butuh jaringan dan hasil server.

## 14. Admin Center (TARGET)

Tidak terdapat prototipe admin; rancangan ini diturunkan dari kebutuhan operasi P1/P2 dan D2.

| Menu | Operasi utama |
|---|---|
| Overview | KPI, status program, tugas yang perlu ditangani |
| Program & Lab | Draft/publish, agenda, kapasitas, informasi Zoom, fasilitator |
| Registrasi | Filter per lab, verifikasi status, waitlist, cancel, export terbatas |
| Attendance | Check-in dan konfirmasi penyelesaian oleh fasilitator |
| Opportunity Inventory | Kurasi sumber, mitra, kuota, syarat, biaya, PIC, expiry |
| Passport & Progress | Status stempel, rencana, review bukti sesuai assignment |
| Follow-up | D+7/30/90, hambatan, PIC dan tenggat |
| Issue & Action Log | Catatan isu pelayanan dan tindakan yang disepakati |
| Reports | Laporan agregat, insight, evaluasi, biaya dan kualitas |
| Access & Privacy | Role, scope, audit, permintaan penghapusan |

## 15. KPI dan pelaporan

Sumber D2 halaman 5 (target ilustratif, bukan hasil aktual):

| Indikator | Target 50 | Target 75 | Target 100 | Definisi produksi usulan |
|---|---:|---:|---:|---|
| Hadir | 50 | 75 | 100 | Registrasi unik dengan attendance attended/completed |
| Asesmen terisi | 43 | 64 | 85 | Peserta hadir dengan asesmen submitted |
| Sesi selesai | 35 | 53 | 70 | Peserta hadir dengan session completed terkonfirmasi |
| Action Plan | 30 | 45 | 60 | Peserta hadir dengan rencana valid |
| Langkah pertama D+7 | 20 | 30 | 40 | Peserta hadir dengan self-report atau konfirmasi langkah selesai sebelum batas D+7; tampilkan status verifikasi terpisah |
| VOP D+30 | 13 | 19 | 25 | Peserta hadir unik dengan minimal satu milestone outcome terverifikasi sampai D+30 |

VOP produksi menghitung `COUNT(DISTINCT user_id)` untuk outcome yang valid dan tidak dicabut pada cohort dan window yang ditetapkan. Bukti dapat berupa langkah terlaksana, kelas selesai yang merupakan milestone layanan, atau rujukan ditindaklanjuti; definisi outcome disepakati sebelum pilot. Registrasi, stempel Explore, dan menyimpan rencana saja tidak dihitung. Untuk VOP lintas program deduplikasi user. Simpan waktu kejadian dan waktu verifikasi; laporan menunjukkan cut-off dan denominasi. Jangan menyebut data pilot sebagai representasi seluruh generasi. Hindari drill-down agregat kelompok kecil yang dapat membuka identitas; threshold publikasi disepakati.

## 16. Security, privacy dan reliability

- HTTPS, HSTS setelah konfigurasi domain stabil, CSP, validasi input, escaping output, CSRF, CORS allowlist jika lintas origin diperlukan, rate limiting, secure cookie, MFA admin, rotasi secrets.
- Token verifikasi email disimpan hash, sekali pakai, masa berlaku usulan 30 menit; resend throttle. Jangan mencatat token di log. GET link membuka halaman konfirmasi, konsumsi token via POST untuk menghindari email scanner otomatis. Login/session fixation protection dan logout revocation.
- Query terparameterisasi, Laravel Form Requests dan Policies, pencegahan IDOR/BOLA, mass assignment allowlist. Bukti unggahan (jika diperlukan) private, MIME/size check, scan dan URL signed singkat.
- Data minimal: nama/email dan lab sesuai P1; hindari NIK, alamat rinci, atribut politik, data sensitif yang tidak diperlukan. Asesmen hanya kebutuhan layanan secara sukarela. Perlindungan peserta di bawah 18 tahun, kebijakan usia dan mekanisme persetujuan wali harus dikonfirmasi sebelum menerima data mereka.
- Notice menjelaskan pengendali data, tujuan, penerima, retensi, hak, dan kontak. Consent tindak lanjut terpisah dari syarat layanan. Retensi TBD; usulan review 90 hari setelah evaluasi, hapus/anonymize yang tidak diperlukan, termasuk siklus backup yang terdokumentasi. Jangan mengklaim kepatuhan hukum telah diaudit.
- Audit akses administratif, perubahan role/kuota/status, verifikasi, export; hindari free text, email, token di telemetry. Export terbatas, encrypted at rest, berumur pendek.
- Target teknis usulan pilot: p95 API baca <500 ms dan mutasi <1 s pada 100 concurrent virtual users di staging (tidak termasuk email eksternal); tidak ada overbooking; backup harian, RPO 24 jam/RTO 4 jam, uji restore sebelum live. Ukur, bukan klaim SLA.

## 17. Repository dan deployment

```text
punyakesempatan/
  apps/
    web/                     # Next.js: portal, passport, BFF
    backend/                 # Laravel API + admin React/Inertia
      app/Modules/
        Identity/
        Catalog/
        Registration/
        Participation/
        Passport/
        Mission/
        Opportunity/
        ActionPlan/
        FollowUp/
        Reporting/
        Notification/
      resources/js/         # Admin UI
      routes/
      database/migrations/
      tests/Feature/
  packages/
    design-tokens/
    api-contracts/
  docs/
    architecture/
    adr/
    openapi/
    runbooks/
  prototypes/
    buka_jalan_landing_page.html
    paspor_buka_jalan.html
  infra/
  .github/workflows/
```

Monorepo diusulkan untuk koordinasi kontrak dan rilis. Environment local/staging/production dengan database, secrets, email sandbox dan konfigurasi terpisah. Reverse proxy TLS, Next.js runtime, PHP-FPM Laravel, worker queue, scheduler setiap menit, MySQL private network, object storage bila diperlukan. Redis hanya jika dibutuhkan. CI: lint/typecheck → unit/integration → build → staging migration → smoke/E2E → approval produksi → deploy → smoke. Migration kompatibel mundur, backup sebelum migration berisiko, rollback aplikasi dan rencana pemulihan database. Monitoring health/readiness, queue lag, email failures, 5xx, disk dan database; log correlation request ID. Hosting belum ditentukan; verifikasi dukungan Node runtime, worker permanen dan cron sebelum memilih shared hosting atau VPS.

## 18. Testing dan acceptance criteria

| ID | Kriteria lulus |
|---|---|
| AC01 | Pengunjung melihat agenda dan lab yang dipublikasikan; draft dan link privat tidak terekspos |
| AC02 | Memilih lab mengisi pilihan form; nama/email invalid ditolak server |
| AC03 | Email terverifikasi dan kuota tersedia menghasilkan satu registrasi confirmed dan satu paspor; retry tidak menggandakan |
| AC04 | Dua request bersamaan untuk satu slot terakhir tidak keduanya confirmed |
| AC05 | Peserta waitlist atau cancelled tidak mendapat joining info |
| AC06 | Pengguna A tidak dapat mengakses paspor/rencana pengguna B via ID yang ditebak |
| AC07 | Explore terbit sekali dari pilihan jalur; Connect tidak bisa diterbitkan peserta; Start terbit dari rencana valid |
| AC08 | Self-report tidak menjadi verified tanpa review petugas scoped; perubahan rencana tidak mewarisi verifikasi lama |
| AC09 | Progres 0/3 hingga 3/3 benar; reload mempertahankan data produksi; reset demo bukan hapus akun |
| AC10 | Filter katalog benar; peluang draft/expired tidak dipromosikan; sumber dan syarat terlihat |
| AC11 | Follow-up D+7/30/90 tepat timezone dan opt-out menghentikan reminder nonwajib |
| AC12 | VOP deduplikasi user, mengecualikan milestone dicabut dan aktivitas tanpa verifikasi |
| AC13 | Admin scoped tidak melihat lab/program lain; audit tercatat, export dibatasi |
| AC14 | Tampilan 360px, tablet dan desktop; keyboard, focus, kontras dan reduced motion diuji |
| AC15 | Backup berhasil dipulihkan, email failure dapat di-retry, kuota konsisten setelah retry |
| AC16 | Tidak ada persyaratan dukungan politik, transfer data ke sistem politik, atau tracking politik; perlindungan usia dipenuhi sebelum live |

Tooling usulan: Pest/PHPUnit untuk domain, policy, transaksi dan API; Vitest/Testing Library untuk UI; Playwright untuk perjalanan pengguna dan admin; load test staging untuk kapasitas. Pengujian aplikasi belum dilakukan dalam penyusunan dokumen ini.

## 19. Backlog dan urutan implementasi

| Epic | Deliverable | Dependensi |
|---|---|---|
| E01 Foundation | Repo, env, database, design token, CI | Keputusan stack |
| E02 Public portal | Landing Buka Jalan dengan gagasan payung, program page P1, konten draft | E01, approval brand |
| E03 Identity | Session, verifikasi, consent, RBAC | E01, privacy policy |
| E04 Registration | Program/lab, kuota, waitlist, konfirmasi | E02/E03 |
| E05 Passport | Empat halaman P2, jalur, stempel, katalog | E04 |
| E06 Action & progress | Rencana, self-report, verification | E05 |
| E07 Pilot ops | Check-in, attendance, agenda, issue log, follow-up, KPI | E04/E06 |
| E08 Release | UAT, security, accessibility, backup, runbook | E01–E07 |
| E09 Expansion | Matching, referral, regional, Impact | Evaluasi pilot |

Jadwal sumber D2: 3–6 Des definisi, 7–10 Des audit mitra, 11–14 Des user discovery, 15–18 Des testing, 19 Des Online Lab (tentatif). Dengan tanggal dokumen 4 Des, waktu sempit: rilis hanya setelah P0 kritis dan gate keamanan lulus. Jika belum siap, gunakan prototipe berlabel demo dan formulir operasional yang aman, bukan pendaftaran palsu. Pop-Up Jan–Feb 2027 adalah eksperimen; evaluasi D+90 19 Mar jika event sesuai rencana, regional Apr–Jun dan festival semester II hanya setelah readiness gate. Tidak ada estimasi engineering atau jaminan selesai pada tanggal tersebut tanpa konfirmasi kapasitas tim.

## 20. ADR dan keputusan terbuka

| ADR | Usulan / keputusan |
|---|---|
| ADR-001 | Domain dan hierarki gagasan → produk tunggal ditetapkan user; landing di `/` dan redirect `/buka-jalan` merupakan usulan |
| ADR-002 | Modular monolith + frontend Next.js; admin Inertia untuk MVP |
| ADR-003 | Session/BFF, bukan token di browser; login email-link vs password TBD |
| ADR-004 | Paspor per registrasi; tidak ada leaderboard; stempel terpisah dari VOP |
| ADR-005 | Kuota atomik setelah verifikasi; waitlist dan kebijakan perubahan lab perlu persetujuan |
| ADR-006 | Connect divalidasi fasilitator; Start independen; perubahan jalur mempertahankan riwayat |
| ADR-007 | Integrasi Zoom/manual link dan referral resmi terlebih dahulu |
| ADR-008 | Data layanan terisolasi dari sistem politik; tidak ada SSO lintas organisasi pada MVP |

**TBD sebelum go-live:** identitas resmi penyelenggara/pengendali data, DNS dan hosting, logo/aset final, mekanisme login, kapasitas per lab, kriteria peserta dan usia, kebijakan biaya/pembatalan, fasilitator dan mitra, Zoom link, retensi, definisi milestone VOP, approval publish, tim dan anggaran development. Form demo tidak memuat persetujuan produksi; dukungan yang diperlukan berasal dari D2 dan merupakan tambahan P2. Admin, API, ERD, BFF, CMS, role, target SLA dan roadmap teknis di dokumen ini adalah rancangan baru yang perlu direview, bukan ekstraksi fitur yang sudah ada.

## 21. Definition of Done

Satu perjalanan lengkap dapat dilakukan dengan akun fiktif di staging: halaman publik → registrasi terverifikasi → paspor → pilih jalur → aktivitas terkonfirmasi fasilitator → simpan rencana → self-report → review → laporan agregat. Tidak ada akses tidak sah, overbooking atau pencampuran data politik. Seluruh AC P0 lulus, runbook dan kebijakan privasi disetujui, serta program resmi dikonfirmasi sebelum label demo dihapus.

**Prinsip akhir:** Punya Kesempatan Sama adalah gagasan/payung; Buka Jalan adalah satu-satunya produk; What's Your Next Step? adalah Desember Edition (Online Lab); Discover → Explore → Connect → Start adalah pengalaman; Personal Action Plan 2027 adalah hasil langsung yang diuji. Digital Passport mendukung perjalanan tersebut, dan Verified Opportunity Progress mengukur kemajuan terverifikasi setelahnya, bukan jumlah stempel.
