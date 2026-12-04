import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { MISSION, NoPassport, PageHead, PATH_LABEL, StampBadge, StatusPill } from "@/components/passport/PassportParts";
import { PathSelector } from "@/components/passport/PathSelector";
import { getMyPassport, type PassportView } from "@/lib/bff/server-session";
import { formatDate } from "@/lib/format";

/** Halaman pribadi: noindex (+ no-store dari next.config.ts untuk /buka-jalan/paspor/**). */
export const metadata: Metadata = {
  title: "Misi",
  robots: { index: false, follow: false, nocache: true },
};

const SELF = "/buka-jalan/paspor/misi";

export default function MissionsPage() {
  return (
    <Suspense fallback={<div className="py-16"><AuthLoading /></div>}>
      <Content />
    </Suspense>
  );
}

async function Content() {
  await connection();

  let result;
  try {
    result = await getMyPassport();
  } catch {
    return <AuthUnavailable retryHref={SELF} />;
  }
  if (result.state === "anon") redirect(`/masuk?next=${SELF}`);
  if (result.state === "none") return <NoPassport />;

  return <Missions passport={result.passport} />;
}

function Missions({ passport }: { passport: PassportView }) {
  const [explore, connect, start] = passport.missions;

  return (
    <div>
      <PageHead
        eyebrow="02 / Explore · Connect · Start"
        title="Misi perjalanan"
        lead="Tiga langkah sederhana, boleh dikerjakan dalam urutan apa pun. Misi bukan syarat untuk mendapat layanan."
      />

      <ol className="grid gap-3">
        <MissionCard mission={explore}>
          <div id="jalur" className="mt-3 scroll-mt-24">
            {passport.selected_path ? (
              <p className="mb-3 text-sm">
                Jalur saat ini: <b>{PATH_LABEL[passport.selected_path]}</b>
                {passport.path_updated_at ? <span className="text-muted"> · diperbarui {formatDate(passport.path_updated_at)}</span> : null}
              </p>
            ) : null}
            <PathSelector passportId={passport.id} current={passport.selected_path} />
          </div>
        </MissionCard>

        <MissionCard mission={connect}>
          <p className="mt-2 rounded-[9px] bg-cream px-3 py-2 text-xs text-muted">
            Tidak ada tombol klaim: fasilitator lab {passport.lab.title} yang mencatat keikutsertaanmu.
          </p>
          <Link href="/buka-jalan/paspor/peluang" className="mt-2 inline-block text-sm font-bold text-deep underline">Lihat katalog peluang →</Link>
        </MissionCard>

        <MissionCard mission={start}>
          <Link href="/buka-jalan/paspor/tindak-lanjut" className="mt-2 inline-block text-sm font-bold text-deep underline">
            {start.awarded ? "Lihat atau revisi rencana →" : "Isi My Next Step →"}
          </Link>
        </MissionCard>
      </ol>

      <p className="mt-4 rounded-[12px] border border-[#ecd5c1] bg-[#fff6eb] px-4 py-3 text-sm text-[#6c4228]">
        Stempel adalah catatan perjalanan — bukan sertifikat kompetensi atau jaminan memperoleh pekerjaan.
      </p>
    </div>
  );
}

function MissionCard({ mission, children }: { mission: PassportView["missions"][number]; children?: React.ReactNode }) {
  const m = MISSION[mission.code];
  const headingId = `misi-${mission.code}`;
  return (
    <li aria-labelledby={headingId} className="flex gap-4 rounded-[18px] border border-line bg-paper p-5">
      <StampBadge mission={mission} />
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 id={headingId} className="font-display text-lg font-bold">{m.no} — {m.title}</h2>
          <StatusPill awarded={mission.awarded} />
        </div>
        <p className="mt-1 text-sm text-muted">{m.how}</p>
        {mission.awarded && mission.awarded_at ? (
          <p className="mt-1 text-xs text-green">Stempel {mission.stamp_label} · {formatDate(mission.awarded_at)}</p>
        ) : null}
        {children}
      </div>
    </li>
  );
}
