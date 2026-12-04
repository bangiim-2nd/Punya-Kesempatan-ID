import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { NextStepForm } from "@/components/passport/NextStepForm";
import { NoPassport, PageHead } from "@/components/passport/PassportParts";
import { CopyPlanButton, FollowUpRespond, ProgressReportForm } from "@/components/passport/ProgressActions";
import {
  getActionPlans,
  getFollowUps,
  getMyPassport,
  type ActionPlanView,
  type FollowUpView,
  type PlanProgressStatus,
} from "@/lib/bff/server-session";
import { formatDate } from "@/lib/format";

/** Halaman pribadi: noindex (+ no-store dari next.config.ts untuk /buka-jalan/paspor/**). */
export const metadata: Metadata = {
  title: "Rencana & tindak lanjut",
  robots: { index: false, follow: false, nocache: true },
};

const SELF = "/buka-jalan/paspor/tindak-lanjut";

const PROGRESS_LABEL: Record<PlanProgressStatus, { text: string; tone: string }> = {
  not_started: { text: "Belum dimulai", tone: "bg-cream text-muted" },
  in_progress: { text: "Sedang berjalan", tone: "bg-[#e8efff] text-blue" },
  blocked: { text: "Terkendala", tone: "bg-[#fff6eb] text-[#6c4228]" },
  self_reported_done: { text: "Selesai menurut laporanmu · menunggu review", tone: "bg-[#fff6eb] text-[#6c4228]" },
  verified: { text: "Terverifikasi petugas", tone: "bg-[#e3f3e9] text-green" },
  needs_revision: { text: "Perlu perbaikan", tone: "bg-[#fdecea] text-[#8a1c12]" },
};

export default function FollowUpPage() {
  return (
    <Suspense fallback={<div className="py-16"><AuthLoading /></div>}>
      <Content />
    </Suspense>
  );
}

async function Content() {
  await connection();

  let passport;
  let plans: ActionPlanView[] | null = null;
  let followUps: FollowUpView[] | null = null;
  try {
    passport = await getMyPassport();
    if (passport.state === "ok") {
      [plans, followUps] = await Promise.all([getActionPlans(passport.passport.id), getFollowUps(passport.passport.id)]);
    }
  } catch {
    return <AuthUnavailable retryHref={SELF} />;
  }
  if (passport.state === "anon") redirect(`/masuk?next=${SELF}`);
  if (passport.state === "none") return <NoPassport />;

  const active = plans?.find((p) => p.status === "active") ?? null;
  const previous = plans?.filter((p) => p.status === "superseded") ?? [];

  return (
    <div className="grid gap-4">
      <PageHead
        eyebrow="05 / My Next Step"
        title="Rencana & tindak lanjut"
        lead="Satu rencana kecil yang bisa dijalankan. Laporan selesai akan direview petugas — tidak otomatis terverifikasi."
      />

      {active ? <ActivePlan plan={active} /> : null}

      <section className="rounded-[18px] border border-line bg-paper p-5 sm:p-6">
        <NextStepForm passportId={passport.passport.id} current={active} suggestedDue={suggestedDue()} />
      </section>

      <section aria-labelledby="fu-title" className="grid gap-3 rounded-[18px] border border-line bg-paper p-5 sm:p-6">
        <h2 id="fu-title" className="font-display text-xl font-bold">Checkpoint tindak lanjut</h2>
        <p className="text-sm text-muted">
          D+7, D+30, dan D+90 dihitung dari tanggal kegiatanmu (WIB). Pengingat email hanya dikirim bila kamu bersedia — atur di
          halaman Paspor Saya.
        </p>
        {followUps && followUps.length > 0 ? (
          <ul className="grid gap-2">
            {followUps.map((f) => (
              <li key={f.id} className="grid gap-2 rounded-xl border border-line p-3 sm:grid-cols-[150px_1fr] sm:items-center">
                <div>
                  <b className="block">D+{f.checkpoint_days}</b>
                  <small className="text-muted">{formatDate(f.due_at, { month: "long" })}</small>
                </div>
                <div className="text-sm">
                  {f.status === "responded" ? <span className="text-green">Sudah ditanggapi</span>
                    : f.status === "skipped" ? <span className="text-muted">Dilewati</span>
                    : f.is_due ? <FollowUpRespond followUp={f} hasPlan={active !== null} />
                    : <span className="text-muted">Belum waktunya{f.status === "opted_out" ? " · tanpa pengingat" : ""}</span>}
                </div>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-muted">Checkpoint akan muncul setelah jadwal kegiatan ditetapkan.</p>
        )}
      </section>

      {previous.length > 0 ? (
        <details className="rounded-[18px] border border-line bg-paper p-5">
          <summary className="cursor-pointer font-bold">Riwayat versi rencana ({previous.length})</summary>
          <ul className="mt-3 grid gap-2">
            {previous.map((p) => (
              <li key={p.id} className="rounded-xl bg-cream p-3 text-sm">
                <b>Versi {p.version}</b> · {p.goal}
                <span className="block text-xs text-muted">Status terakhir: {PROGRESS_LABEL[p.progress_status].text}</span>
              </li>
            ))}
          </ul>
        </details>
      ) : null}
    </div>
  );
}

/** +7 hari dalam zona WIB (YYYY-MM-DD). Komponen ini per-request (connection()). */
function suggestedDue(): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Jakarta" }).format(new Date(Date.now() + 7 * 864e5));
}

function ActivePlan({ plan }: { plan: ActionPlanView }) {
  const label = PROGRESS_LABEL[plan.progress_status];
  // Hanya keputusan atas laporan TERBARU yang relevan (review QA M4).
  const lastReview = plan.updates[0]?.review ?? null;

  return (
    <section aria-labelledby="active-plan-title" className="grid gap-4 rounded-[18px] border border-line bg-paper p-5 sm:p-6">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 id="active-plan-title" className="font-display text-xl font-bold">Rencana aktif · versi {plan.version}</h2>
        <span className={`rounded-full px-2.5 py-1 text-xs font-bold ${label.tone}`}>{label.text}</span>
      </div>
      <dl className="grid grid-cols-[110px_1fr] gap-x-3 gap-y-1.5 text-sm">
        <dt className="text-muted">Tujuan</dt><dd>{plan.goal}</dd>
        <dt className="text-muted">Tindakan</dt><dd>{plan.action}</dd>
        <dt className="text-muted">Hambatan</dt><dd>{plan.barrier ?? "—"}</dd>
        <dt className="text-muted">Target</dt><dd>{plan.due_date ? formatDate(plan.due_date + "T00:00:00+07:00", { month: "long" }) : "Belum ditentukan"}</dd>
        {plan.support_needed ? (<><dt className="text-muted">Bantuan</dt><dd>{plan.support_needed}</dd></>) : null}
      </dl>
      {lastReview?.decision === "needs_revision" ? (
        <p className="rounded-[9px] border border-[#f3c1bb] bg-[#fdecea] px-3 py-2.5 text-sm text-[#8a1c12]">
          Petugas meminta perbaikan{lastReview.reason ? `: ${lastReview.reason}` : "."}
        </p>
      ) : null}
      <CopyPlanButton plan={plan} />
      {plan.progress_status !== "verified" ? <ProgressReportForm key={plan.id} planId={plan.id} /> : (
        <p className="text-sm text-green">Rencana ini sudah terverifikasi. Buat rencana berikutnya untuk langkah baru.</p>
      )}
    </section>
  );
}
