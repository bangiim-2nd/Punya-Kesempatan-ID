import type { Metadata } from "next";
import Link from "next/link";
import { connection } from "next/server";
import { Suspense } from "react";
import { Icon } from "@/components/icons";
import { Eyebrow, SectionHead, Wrap } from "@/components/site/SectionHead";
import { journey, site } from "@/content/buka-jalan";
import { getProgramPage } from "@/lib/api/public-catalog";
import { formatDate, formatTime } from "@/lib/format";

export const metadata: Metadata = {
  title: { absolute: "Buka Jalan — #PunyaKesempatanSama" },
  description:
    "Buka Jalan mempermudah akses terhadap peluang dan pendampingan karier, keterampilan, dan usaha — Discover, Explore, Connect, Start.",
  alternates: { canonical: "/" },
};

const btn =
  "inline-flex min-h-12 items-center justify-center gap-2.5 rounded-[11px] px-[15px] py-3 text-[13px] font-extrabold sm:px-[21px] sm:py-[13px] sm:text-[15px]";

/** Landing utama Buka Jalan dengan gagasan payung Punya Kesempatan Sama (Blueprint §6). */
export default function Home() {
  return (
    <Wrap>
      <section
        aria-labelledby="home-title"
        className="relative isolate mt-3.5 overflow-hidden rounded-bj bg-ink px-5 py-9 text-white sm:mt-[26px] sm:rounded-[27px] sm:px-[46px] sm:py-[60px] before:absolute before:-right-[100px] before:-top-[145px] before:-z-10 before:size-[460px] before:rotate-[-30deg] before:rounded-[75px] before:border-[55px] before:border-orange before:opacity-[.12] before:content-['']"
      >
        <Eyebrow className="text-[#ffac81]">{site.umbrella} / {site.hashtag}</Eyebrow>
        <h1
          id="home-title"
          className="my-4 max-w-[820px] font-display text-[clamp(39px,8vw,84px)] font-black leading-[1.05] tracking-[-0.035em]"
        >
          Setiap orang <span className="text-[#ff8b50]">punya kesempatan</span> untuk melangkah.
        </h1>
        <p className="max-w-[560px] text-sm text-[#d5d9dd] sm:text-base">
          Buka Jalan mempermudah akses terhadap peluang dan pendampingan karier, keterampilan, dan usaha — lalu membantu
          mencatat langkah nyata yang kamu ambil.
        </p>
        <div className="mt-6 flex flex-wrap gap-2 sm:gap-3">
          <Link href={site.programPath} className={`${btn} bg-orange text-ink hover:bg-[#FF7B40]`}>
            Lihat Buka Jalan 00 <Icon name="right" />
          </Link>
          <Link href="/tentang" className={`${btn} border border-[#747a81] text-white hover:bg-white/5`}>
            Tentang Buka Jalan
          </Link>
        </div>
        <p className="mt-4 text-[11px] text-[#b4bbc3]">
          Halaman demo • Layanan terbuka tanpa syarat keanggotaan atau dukungan politik.
        </p>
      </section>

      <section aria-labelledby="journey-title" className="pt-12 sm:pt-14 lg:pt-[76px]">
        <SectionHead
          id="journey-title"
          eyebrow="Pengalaman Buka Jalan"
          title="Discover → Explore → Connect → Start."
          lead="Mulai dari mengenali pilihan, memilih tujuan, terhubung dengan sesi dan fasilitator, sampai menyusun Personal Action Plan 2027."
        />
        <ol className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
          {journey.map((step, i) => (
            <li key={step.key} className="rounded-[18px] border border-line bg-paper p-5">
              <span className="text-[11px] font-extrabold text-muted">0{i + 1}</span>
              <Icon name={step.icon} className="mt-2 size-[25px] text-deep" />
              <b className="mt-2 block font-display text-lg">{step.title}</b>
              <small className="text-xs text-muted">{step.caption}</small>
            </li>
          ))}
        </ol>
      </section>

      <section aria-labelledby="featured-title" className="pt-12 sm:pt-14 lg:pt-[76px]">
        <SectionHead id="featured-title" eyebrow={site.edition} title="Program yang sedang disiapkan." />
        <Suspense fallback={<FeaturedSkeleton />}>
          <FeaturedProgram />
        </Suspense>
      </section>
    </Wrap>
  );
}

async function FeaturedProgram() {
  await connection();

  let result;
  try {
    result = await getProgramPage(site.programSlug);
  } catch {
    return (
      <p role="status" className="rounded-[18px] border border-line bg-paper p-6 text-muted">
        Informasi program sedang tidak dapat dimuat. <Link className="font-bold text-deep underline" href="/">Coba lagi</Link>
      </p>
    );
  }

  if (!result.ok) {
    return (
      <p role="status" className="rounded-[18px] border border-line bg-paper p-6 text-muted">
        Belum ada program yang dipublikasikan.
      </p>
    );
  }

  const { program, labs } = result.data;
  return (
    <article aria-labelledby="featured-program" className="grid gap-5 rounded-3xl bg-[#ebe5da] p-5 sm:p-8 lg:grid-cols-[1.1fr_.9fr] lg:items-center">
      <div>
        <Eyebrow>{program.is_demo ? "Demo • " : ""}{program.schedule_status === "tentative" ? "Jadwal tentatif" : "Jadwal terkonfirmasi"}</Eyebrow>
        <h3 id="featured-program" className="mt-2.5 font-display text-[clamp(26px,3vw,38px)] font-extrabold leading-[1.12] tracking-[-0.035em]">
          {program.title}
        </h3>
        {program.summary ? <p className="mt-3 text-[#515b63]">{program.summary}</p> : null}
        <Link href={site.programPath} className={`${btn} mt-5 bg-orange text-ink hover:bg-[#FF7B40]`}>
          Detail program <Icon name="right" />
        </Link>
      </div>
      <ul className="grid gap-2.5 rounded-[18px] border border-line bg-paper p-5 text-sm">
        <li className="flex items-center gap-2.5">
          <Icon name="calendar" className="size-5 text-deep" />
          {formatDate(program.starts_at, { month: "long" })} • {formatTime(program.starts_at)}–{formatTime(program.ends_at)} WIB
        </li>
        <li className="flex items-center gap-2.5">
          <Icon name="video" className="size-5 text-deep" />
          {program.delivery_mode === "online" ? "Online via Zoom" : program.delivery_mode}
        </li>
        <li className="flex items-center gap-2.5">
          <Icon name="users" className="size-5 text-deep" />
          {labs.length ? labs.map((l) => l.title).join(" • ") : "Pilihan lab segera diumumkan"}
        </li>
      </ul>
    </article>
  );
}

function FeaturedSkeleton() {
  return (
    <div aria-busy="true" className="h-56 rounded-3xl bg-[#ebe5da] motion-safe:animate-pulse">
      <span className="sr-only">Memuat program…</span>
    </div>
  );
}
