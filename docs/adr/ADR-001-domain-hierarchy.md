# ADR-001: Domain dan hierarki produk

- Status: Accepted (domain) / Proposed (routing)
- Tanggal: 2026-12-04 (diperbarui 2026-12-05, E02)
- Sumber: Blueprint Buka Jalan v1.1 §6, §20

## Keputusan
punyakesempatan.id; Punya Kesempatan Sama = payung; Buka Jalan = satu-satunya produk. Landing di `/`, program di `/buka-jalan/00`, dan `/buka-jalan` redirect permanen ke `/`.

## Konsekuensi (E02)
- Redirect memakai **308** (Next.js `permanent: true`). 308 adalah padanan permanen 301 yang mempertahankan method; mesin pencari memperlakukannya sama. Next 16 tidak lagi menyediakan opsi `statusCode: 301`.
- Konten dinamis (program, lab, agenda) berasal dari API publik `GET /api/v1/programs/{slug}[/labs|/agenda]`, yang hanya menampilkan program `published` (AC01). Draft, closed, dan archived menghasilkan 404 generik.
- Copy pendukung (tentang, FAQ, intro sesi dialog, footer) diambil dari prototipe P1 dan disimpan di `apps/web/src/content/buka-jalan.ts` sebagai DRAFT.
- Halaman publik dirender sebagai Partial Prerender. Shell-nya statis, sedangkan data di-stream saat request dan di-cache `cacheLife("minutes")`, sehingga build/CI tidak membutuhkan backend. Kegagalan API tidak di-cache dan ditampilkan sebagai state error dengan tombol "Coba lagi".
- Formulir simulasi P1 **tidak** dipindahkan. Bagian registrasi hanya menampilkan status sampai E04 (Blueprint §19: tidak boleh ada pendaftaran palsu).

## Pertanyaan terbuka
- **Copy penyelenggara & sesi dialog.** P1 menyebut "rancangan kegiatan PKS" dan sesi "Presiden PKS Mendengar", sedangkan rundown EO menyebutnya "Dialog publik". Identitas resmi penyelenggara masih TBD (§20). Kedua teks ini adalah data/konten yang bisa diganti tanpa perubahan kode.
- Hak penggunaan foto konsep (`apps/web/src/assets/program-concept.jpg`) perlu dikonfirmasi (§13).
- Headline landing `/` ("Setiap orang punya kesempatan untuk melangkah.") adalah copy usulan yang menunggu approval brand.
