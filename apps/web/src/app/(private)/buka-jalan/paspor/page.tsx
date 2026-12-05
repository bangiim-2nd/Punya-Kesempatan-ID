import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { Icon } from "@/components/icons";
import { NoPassport, PATH_LABEL, ProgressCard } from "@/components/passport/PassportParts";
import { Eyebrow } from "@/components/site/SectionHead";
import { getCheckIn, getMyPassport, type PassportView } from "@/lib/bff/server-session";
import { formatDate, formatTime } from "@/lib/format";

/** Halaman pribadi: noindex (+ no-store dari next.config.ts untuk /buka-jalan/paspor/**). */
export const metadata: Metadata = {
  title: "Beranda",
  robots: { index: false, follow: false, nocache: true },
};

const SELF = "/buka-jalan/paspor";

export default function PassportHome() {
  return (
    <Suspense fallback={<div className="py-16"><AuthLoading /></div>}>
      <Content />
    </Suspense>
  );
}

async function Content() {
  await connection(); // di luar try: halaman per-request, tidak pernah ter-cache statis

  let result;
  let checkedIn = false;
  try {
    result = await getMyPassport();
    if (result.state === "ok") checkedIn = Boolean((await getCheckIn(result.passport.registration_id))?.submitted_at);
  } catch {
    return <AuthUnavailable retryHref={SELF} />;
  }
  if (result.state === "anon") redirect(`/masuk?next=${SELF}`);
  if (result.state === "none") return <NoPassport />;

  return <Home passport={result.passport} checkedIn={checkedIn} />;
}

const QUICK = [
  { path: "career", icon: "brief", tone: "bg-[#FFE5D9] text-deep", hint: "Persiapan kerja & CV" },
  { path: "skill", icon: "book", tone: "bg-[#e8efff] text-blue", hint: "Belajar & portofolio" },
  { path: "business", icon: "bulb", tone: "bg-[#e3f3e9] text-green", hint: "Ide & karya" },
] as const;

function Home({ passport, checkedIn }: { passport: PassportView; checkedIn: boolean }) {
  return (
    <div className="grid gap-5">
      <section className="grid gap-5 lg:grid-cols-[1.1fr_.9fr] lg:items-center">
        <div>
          <Eyebrow>01 / Start here</Eyebrow>
          <h1 className="mt-2 font-display text-[clamp(32px,5vw,52px)] font-extrabold leading-[1.05] tracking-[-0.035em]">
            Satu langkah,
            <br />
            membuka jalan.
          </h1>
          <p className="mt-3 max-w-md text-muted">
            Temukan kesempatan, pilih bantuan yang kamu butuhkan, dan catat langkah berikutnya.
          </p>
          <Link href={`${SELF}/misi`} className="mt-5 inline-flex min-h-12 items-center gap-2 rounded-[11px] bg-orange px-5 font-extrabold text-ink hover:bg-[#FF7B40]">
            Lihat misi saya <Icon name="arrow" className="size-5" />
          </Link>
        </div>
        <ProgressCard passport={passport} />
      </section>

      <section aria-labelledby="jalur-title" className="grid gap-3">
        <div className="flex items-end justify-between">
          <h2 id="jalur-title" className="font-display text-xl font-bold">Temukan jalurmu</h2>
          <small className="text-muted">
            {passport.selected_path ? `Jalur saat ini: ${PATH_LABEL[passport.selected_path]}` : "Belum memilih jalur"}
          </small>
        </div>
        <ul className="grid gap-3 sm:grid-cols-3">
          {QUICK.map((q) => (
            <li key={q.path}>
              <Link href={`${SELF}/misi#jalur`} className="flex h-full items-center gap-3 rounded-[18px] border border-line bg-paper p-4 hover:border-orange">
                <span className={`grid size-11 place-items-center rounded-xl ${q.tone}`}>
                  <Icon name={q.icon} className="size-5" />
                </span>
                <span>
                  <b className="block">{PATH_LABEL[q.path]}</b>
                  <small className="text-xs text-muted">{q.hint}</small>
                </span>
              </Link>
            </li>
          ))}
        </ul>
      </section>

      <section aria-labelledby="checkin-card-title" className="flex flex-wrap items-center justify-between gap-3 rounded-[18px] border border-line bg-paper p-5">
        <div>
          <h2 id="checkin-card-title" className="font-display text-lg font-bold">Opportunity Check-In</h2>
          <p className="text-sm text-muted">
            {checkedIn
              ? "Terima kasih, jawabanmu sudah kami terima. Kamu bisa memperbaruinya kapan saja."
              : "Opsional · ±2 menit. Ceritakan kesempatan dan dukungan yang kamu butuhkan."}
          </p>
        </div>
        <Link href={`${SELF}/check-in`} className="text-sm font-bold text-deep underline">
          {checkedIn ? "Lihat jawaban →" : "Isi check-in →"}
        </Link>
      </section>

      <div className="grid gap-3 lg:grid-cols-2">
        <section aria-labelledby="nextstep-title" className="grid content-start gap-2 rounded-[18px] border border-line bg-paper p-5">
          <div className="flex items-center gap-3">
            <span className="grid size-11 place-items-center rounded-xl bg-[#FFE5D9] text-deep"><Icon name="step" className="size-5" /></span>
            <div>
              <h2 id="nextstep-title" className="font-display text-lg font-bold">My Next Step</h2>
              <small className="text-muted">Rencanakan satu tindakan.</small>
            </div>
          </div>
          <p className="text-sm text-muted">
            {passport.missions[2]?.awarded
              ? "Rencanamu tersimpan. Perbarui kemajuannya kapan saja."
              : "Belum ada rencana. Mulai dari langkah kecil yang bisa diselesaikan."}
          </p>
          <Link href={`${SELF}/tindak-lanjut`} className="text-sm font-bold text-deep underline">
            {passport.missions[2]?.awarded ? "Lihat rencana →" : "Buat rencana →"}
          </Link>
        </section>

        <section aria-labelledby="event-title" className="flex gap-4 rounded-[18px] border border-line bg-paper p-5">
          <div className="grid h-16 w-14 shrink-0 place-items-center rounded-xl bg-ink text-center text-white">
            <b className="text-xl leading-none">{passport.program.starts_at ? formatDate(passport.program.starts_at, { day: "numeric", month: undefined, year: undefined }) : "—"}</b>
            <small className="text-[10px] font-bold tracking-wider">{passport.program.starts_at ? formatDate(passport.program.starts_at, { day: undefined, month: "short", year: undefined }).toUpperCase() : ""}</small>
          </div>
          <div className="grid content-start gap-1">
            <Eyebrow>Kegiatanmu</Eyebrow>
            <h2 id="event-title" className="font-display text-lg font-bold">{passport.program.title}</h2>
            <p className="text-sm text-muted">
              {passport.lab.title}
              {passport.program.starts_at ? ` · ${formatTime(passport.program.starts_at)} WIB` : ""}
            </p>
            <Link href={`/buka-jalan/${passport.program.slug}/konfirmasi`} className="text-sm font-bold text-deep underline">
              Status & akses Zoom →
            </Link>
          </div>
        </section>
      </div>
    </div>
  );
}
