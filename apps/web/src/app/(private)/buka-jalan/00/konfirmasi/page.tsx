import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { CancelRegistrationButton } from "@/components/account/CancelRegistrationButton";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { Eyebrow, Wrap } from "@/components/site/SectionHead";
import { site } from "@/content/buka-jalan";
import { getJoiningInfo, getMyRegistrations, type MyRegistration } from "@/lib/bff/server-session";

/** Halaman pribadi: noindex (+ no-store dari next.config.ts untuk /buka-jalan/:edition/konfirmasi). */
export const metadata: Metadata = {
  title: "Status pendaftaran",
  robots: { index: false, follow: false, nocache: true },
};

const SLUG = site.programSlug;
const SELF = `${site.programPath}/konfirmasi`;

export default function KonfirmasiPage() {
  return (
    <Wrap className="max-w-3xl">
      <Suspense fallback={<div className="py-16"><AuthLoading /></div>}>
        <Content />
      </Suspense>
    </Wrap>
  );
}

async function Content() {
  await connection(); // di luar try: halaman per-request, tidak pernah ter-cache statis

  let regs;
  try {
    regs = await getMyRegistrations();
  } catch {
    return <div className="py-16"><AuthUnavailable retryHref={SELF} /></div>;
  }
  if (regs === null) redirect(`/masuk?next=${SELF}`);

  const reg = regs.find((r) => r.program_slug === SLUG);

  return (
    <div className="grid gap-4 py-8 sm:py-12">
      <Eyebrow>Buka Jalan {SLUG} — status pendaftaran</Eyebrow>
      {reg ? <StatusCard reg={reg} /> : <NoRegistration />}
    </div>
  );
}

function NoRegistration() {
  return (
    <section className="grid gap-3 rounded-[18px] border border-line bg-paper p-6">
      <h1 className="font-display text-2xl font-extrabold">Belum ada pendaftaran</h1>
      <p className="text-sm text-muted">Akun ini belum terdaftar di program ini.</p>
      <Link href={`${site.programPath}#registrasi`} className="text-sm font-bold text-deep underline">Lihat pendaftaran</Link>
    </section>
  );
}

const STATUS: Record<MyRegistration["status"], { title: string; tone: string; body: string }> = {
  pending_verification: {
    title: "Menunggu verifikasi email",
    tone: "bg-[#fff6eb] border-[#ecd5c1]",
    body: "Buka tautan verifikasi di email-mu. Kuota baru dihitung setelah email terverifikasi.",
  },
  confirmed: {
    title: "Pendaftaran terkonfirmasi",
    tone: "bg-[#e3f3e9] border-[#bfe3cd]",
    body: "Tempatmu sudah aman dan Digital Passport-mu aktif.",
  },
  waitlisted: {
    title: "Kamu di daftar tunggu",
    tone: "bg-[#fff6eb] border-[#ecd5c1]",
    body: "Kuota lab ini sedang penuh. Kamu akan dikonfirmasi otomatis sesuai urutan bila ada tempat, dan kami mengabarimu lewat email.",
  },
  cancelled: {
    title: "Pendaftaran dibatalkan",
    tone: "bg-paper border-line",
    body: "Pendaftaran ini sudah dibatalkan.",
  },
  expired: {
    title: "Pendaftaran kedaluwarsa",
    tone: "bg-paper border-line",
    body: "Email tidak diverifikasi tepat waktu. Kamu dapat mendaftar ulang selama pendaftaran dibuka.",
  },
};

function StatusCard({ reg }: { reg: MyRegistration }) {
  const s = STATUS[reg.status];
  return (
    <section aria-labelledby="status-title" className={`grid gap-4 rounded-[18px] border p-6 ${s.tone}`}>
      <div>
        <h1 id="status-title" className="font-display text-[clamp(24px,4vw,32px)] font-extrabold leading-tight">{s.title}</h1>
        <p className="mt-1 text-sm text-[#3d454d]">{reg.program_title} • {reg.lab_title}</p>
      </div>
      <p className="text-sm">{s.body}</p>

      {reg.status === "confirmed" ? (
        <Suspense fallback={<p role="status" className="text-sm text-muted">Memuat informasi akses…</p>}>
          <JoiningInfo registrationId={reg.id} />
        </Suspense>
      ) : null}

      <div className="flex flex-wrap items-center gap-3">
        {reg.status === "confirmed" ? (
          <Link href="/buka-jalan/paspor" className="inline-flex min-h-11 items-center rounded-[11px] bg-orange px-4 text-sm font-extrabold text-ink hover:bg-[#ff874b]">
            Buka Digital Passport
          </Link>
        ) : null}
        {reg.status === "expired" ? (
          <Link href={`${site.programPath}#registrasi`} className="text-sm font-bold text-deep underline">Daftar ulang</Link>
        ) : null}
        {reg.can_cancel ? <CancelRegistrationButton registrationId={reg.id} wasConfirmed={reg.status === "confirmed"} /> : null}
      </div>
    </section>
  );
}

async function JoiningInfo({ registrationId }: { registrationId: string }) {
  const info = await getJoiningInfo(registrationId);

  if (!info?.available || !info.joining_info) {
    return (
      <p className="rounded-[9px] bg-white/70 px-3 py-2.5 text-sm">
        Tautan Zoom akan tampil di sini setelah diumumkan penyelenggara.
      </p>
    );
  }

  // Hanya https yang dirender sebagai tautan (cegah javascript:/data: dari input operator).
  const safe = /^https:\/\/[^\s"'<>]+$/.test(info.joining_info);
  return (
    <div className="grid gap-1 rounded-[9px] bg-white/70 px-3 py-2.5 text-sm">
      <b>Akses Online Lab</b>
      {safe ? (
        <a href={info.joining_info} target="_blank" rel="noopener noreferrer" className="break-all font-bold text-deep underline">
          Gabung lewat Zoom
        </a>
      ) : (
        <span className="break-all">{info.joining_info}</span>
      )}
      <small className="text-muted">Jangan bagikan tautan ini — khusus untuk peserta terkonfirmasi.</small>
    </div>
  );
}
