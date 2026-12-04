import type { Metadata } from "next";
import Link from "next/link";
import { ProsePage } from "@/components/site/ProsePage";
import { site } from "@/content/buka-jalan";

export const metadata: Metadata = {
  title: "Tentang",
  description: "Punya Kesempatan Sama adalah gagasan; Buka Jalan adalah layanan untuk menemukan peluang dan menyusun langkah nyata.",
  alternates: { canonical: "/tentang" },
};

export default function TentangPage() {
  return (
    <ProsePage eyebrow={`${site.umbrella} / Buka Jalan`} title="Tentang Buka Jalan" status="Konten draft — menunggu persetujuan brand dan program.">
      <p>
        <b>{site.umbrella}</b> adalah gagasan payung: setiap orang layak mendapat akses yang adil terhadap peluang
        karier, keterampilan, dan usaha. <b>Buka Jalan</b> adalah layanan yang menerjemahkan gagasan itu menjadi
        langkah nyata.
      </p>
      <h2>Bagaimana Buka Jalan bekerja</h2>
      <ul>
        <li><b>Discover</b> — mengenali pilihan peluang dan pendampingan.</li>
        <li><b>Explore</b> — memilih jalur tujuan: karier, keterampilan, usaha, akses, atau proyek sosial.</li>
        <li><b>Connect</b> — mengikuti sesi lab bersama fasilitator.</li>
        <li><b>Start</b> — menyusun Personal Action Plan 2027 dan menindaklanjutinya.</li>
      </ul>
      <p>
        Digital Passport membantu mencatat perjalanan tersebut. Paspor bukan syarat mendapatkan layanan dan bukan bukti
        kompetensi; tidak ada peringkat antarpeserta.
      </p>
      <h2>Prinsip layanan</h2>
      <ul>
        <li>Terbuka berdasarkan kriteria program — tanpa syarat keanggotaan atau dukungan politik.</li>
        <li>Data minimal: nama, email, dan pilihan lab.</li>
        <li>Data peserta tidak digunakan untuk profil, segmentasi, atau penargetan politik.</li>
      </ul>
      <p>
        Program pertama: <Link className="font-bold text-deep underline" href={site.programPath}>Buka Jalan 00 — Online Opportunity Lab</Link>.
      </p>
    </ProsePage>
  );
}
