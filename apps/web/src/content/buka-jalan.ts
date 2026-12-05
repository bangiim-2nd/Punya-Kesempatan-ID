/**
 * Konten statis DRAFT — disalin dari prototipe P1 (prototypes/buka_jalan_landing_page.html).
 * Status: menunggu approval brand & program (Blueprint §19 E02, §20).
 * Data dinamis (program, lab, agenda) datang dari API; teks di sini hanya copy pendukung.
 */

export const site = {
  name: "Buka Jalan",
  umbrella: "Punya Kesempatan Sama",
  hashtag: "#PunyaKesempatanSama",
  edition: "Desember Edition: What’s Your Next Step?",
  programSlug: "00",
  programPath: "/buka-jalan/00",
} as const;

export const journey = [
  { key: "discover", icon: "search", title: "Discover", caption: "Kenali pilihan" },
  { key: "explore", icon: "compass", title: "Explore", caption: "Pilih tujuan" },
  { key: "connect", icon: "connect", title: "Connect", caption: "Ikuti sesi lab" },
  { key: "start", icon: "arrow", title: "Start", caption: "Buat action plan" },
] as const;

export const about = {
  eyebrow: "01 / Tentang program",
  title: "Profil Buka Jalan Online Lab",
  paragraphs: [
    "Buka Jalan 00 adalah uji coba awal layanan pengembangan diri yang dirancang untuk membantu peserta mengenali kebutuhan, menemukan pilihan bantuan, dan menyusun langkah lanjutan.",
    "Program ini merupakan rancangan kegiatan PKS dengan akses layanan yang terbuka berdasarkan kriteria program. Tidak ada syarat keanggotaan atau dukungan politik untuk mengikuti layanan.",
  ],
  photo: {
    alt: "Fasilitator memandu sesi praktik membuat konten digital di depan peserta muda yang duduk dengan laptop",
    caption: "Visual konsep program sebelumnya; Online Lab dilaksanakan daring.",
  },
};

export const labsSection = {
  eyebrow: "02 / Opportunity Labs",
  title: "Tiga pilihan sesi.",
  lead: "Setiap peserta dapat memilih satu breakout room sesuai kebutuhan. Isi dan fasilitator masih dalam tahap persiapan.",
};

export const agendaSection = {
  eyebrow: "03 / Program agenda",
  lead: "Jadwal rancangan Online Lab. Waktu, pembicara, dan ketersediaan layanan belum dikonfirmasi.",
  highlight: {
    eyebrow: "Sesi dialog publik / usulan",
    title: "Presiden PKS Mendengar",
    body: "Dialog untuk menyampaikan hambatan akses kesempatan, mendengarkan tanggapan, dan mencatat tindak lanjut sesuai kewenangan. Kehadiran tokoh masih perlu dikonfirmasi.",
    tagline: "25 menit • Dialog & klarifikasi • Catatan tindak lanjut",
  },
};

export const registrationSection = {
  eyebrow: "04 / Registration",
  title: "Registrasi Online Lab.",
  notOpen:
    "Pendaftaran belum dibuka. Jadwal, kriteria peserta, dan kapasitas resmi akan diumumkan penyelenggara sebelum registrasi dibuka.",
  nextSteps: [
    "Isi nama, email, dan pilihan lab",
    "Verifikasi email (tautan berlaku 30 menit)",
    "Konfirmasi kuota — atau masuk daftar tunggu bila penuh",
    "Akses Zoom dan Digital Passport setelah terkonfirmasi",
  ],
};

export const faq = [
  {
    q: "Apakah pendaftaran sudah dibuka?",
    a: "Belum. Jadwal dan ketersediaan kegiatan harus dikonfirmasi oleh penyelenggara.",
  },
  {
    q: "Apakah harus anggota PKS?",
    a: "Rancangan layanan tidak mensyaratkan keanggotaan atau dukungan politik. Kriteria peserta dan kapasitas resmi perlu diumumkan sebelum pendaftaran dibuka.",
  },
  {
    q: "Apakah kegiatan berbayar?",
    a: "Biaya pendaftaran belum ditetapkan. Informasi biaya dan persyaratan akan dicantumkan jika kegiatan resmi dibuka.",
  },
  {
    q: "Bagaimana cara mendapatkan Digital Passport?",
    a: "Peserta yang terkonfirmasi akan mendapat akses paspor. Paspor adalah alat pencatatan perjalanan, bukan syarat mendapatkan layanan atau bukti kompetensi.",
  },
  {
    q: "Apakah bisa mengikuti semua Lab?",
    a: "Untuk pilot, setiap peserta memilih satu breakout room karena sesi berlangsung bersamaan.",
  },
  {
    q: "Bagaimana data peserta dilindungi?",
    a: "Data yang diminta minimal: nama, email, dan pilihan lab. Kebijakan privasi, masa retensi, mekanisme penghapusan, serta perlindungan khusus peserta di bawah 18 tahun sedang disiapkan dan wajib disetujui sebelum pendaftaran dibuka.",
  },
] as const;

/**
 * Identitas penyelenggara (TBD §20 dijawab pemilik produk 2026-12-05; ADR-008: konten informasi,
 * bukan dasar akses/pemrosesan data). `socials` sengaja kosong sampai akun resmi ditetapkan —
 * kolom media sosial hanya tampil bila diisi (tanpa skrip/embed pihak ketiga).
 */
export const organizer = {
  label: "Diselenggarakan oleh:",
  name: "Bidang Teknologi, Industri dan Lingkungan Hidup PKS",
  url: "https://pks.id",
  logo: { src: "/brand/pks-bidang-til.png", width: 600, height: 364 },
  socials: [] as { label: string; href: string }[],
};

export const footer = {
  disclaimer:
    "Rancangan profil kegiatan dan registrasi untuk Buka Jalan 00, program usulan PKS. Informasi di halaman ini bukan pengumuman penyelenggaraan atau pendaftaran resmi.",
  version: "Portal v0.2 (demo)",
};
