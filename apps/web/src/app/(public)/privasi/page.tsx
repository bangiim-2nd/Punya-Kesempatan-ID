import type { Metadata } from "next";
import { ProsePage } from "@/components/site/ProsePage";

export const metadata: Metadata = {
  title: "Privasi",
  description: "Prinsip perlindungan data Buka Jalan (draft).",
  alternates: { canonical: "/privasi" },
};

/**
 * BUKAN kebijakan privasi resmi. Pengendali data, retensi, dan kebijakan usia masih
 * TBD (Blueprint §20). Halaman ini hanya menyatakan prinsip desain §16 hingga teks
 * resmi disetujui — pendaftaran tidak boleh dibuka sebelum itu (§21).
 */
export default function PrivasiPage() {
  return (
    <ProsePage
      eyebrow="Privasi"
      title="Perlindungan data peserta"
      status="Draft prinsip — kebijakan privasi resmi belum disetujui. Pendaftaran tidak akan dibuka sebelum kebijakan resmi terbit."
    >
      <h2>Data yang akan diminta</h2>
      <ul>
        <li>Nama dan email — untuk verifikasi dan komunikasi kegiatan.</li>
        <li>Pilihan lab — untuk alokasi sesi.</li>
        <li>Rencana tindakan dan laporan kemajuan — hanya bila kamu mengisinya.</li>
      </ul>
      <p>Kami tidak meminta NIK/KTP, alamat rinci, CV wajib, agama, atau preferensi politik.</p>{/* bj-guardrail-ignore: teks pemberitahuan bahwa data ini TIDAK dikumpulkan, bukan field */}

      <h2>Prinsip penggunaan</h2>
      <ul>
        <li>Persetujuan layanan terpisah dari persetujuan tindak lanjut; tindak lanjut bersifat sukarela dan bisa dihentikan.</li>
        <li>Data layanan terisolasi dari aktivitas, basis keanggotaan, atau kampanye politik mana pun.</li>
        <li>Akses petugas dibatasi sesuai peran dan program; aksi administratif dicatat.</li>
        <li>Laporan dampak bersifat agregat tanpa identitas.</li>
      </ul>

      <h2>Yang masih ditetapkan</h2>
      <ul>
        <li>Identitas resmi penyelenggara dan pengendali data.</li>
        <li>Masa retensi dan mekanisme penghapusan data.</li>
        <li>Kebijakan peserta di bawah 18 tahun dan persetujuan wali.</li>
      </ul>
    </ProsePage>
  );
}
