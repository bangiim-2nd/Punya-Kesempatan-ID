import { Suspense } from "react";
import { Icon } from "@/components/icons";
import { Eyebrow } from "@/components/site/SectionHead";
import { registrationSection } from "@/content/buka-jalan";
import type { Lab, Program } from "@/lib/api/public-catalog";
import { formatDate } from "@/lib/format";
import { RegistrationForm } from "./RegistrationForm";

/**
 * Bagian registrasi halaman program.
 * - Pendaftaran dibuka (dan pemberitahuan privasi tersedia) → formulir nyata (E04).
 * - Selain itu → hanya status; tidak ada simulasi yang menyerupai pendaftaran resmi
 *   (Blueprint §19: "bukan pendaftaran palsu").
 */
export function RegistrationStatus({
  program,
  labs,
  privacyNoticeVersion,
}: {
  program: Program;
  labs: Lab[];
  privacyNoticeVersion: string | null;
}) {
  const formAvailable = program.registration.state === "open" && privacyNoticeVersion !== null && labs.length > 0;
  const { state, opens_at, closes_at } = program.registration;

  const statusText =
    state === "open"
      ? `Pendaftaran dibuka${closes_at ? ` hingga ${formatDate(closes_at, { hour: "2-digit", minute: "2-digit" })} WIB` : ""}. Formulir sedang tidak dapat dimuat; coba lagi sebentar.`
      : state === "closed"
        ? "Pendaftaran untuk program ini sudah ditutup."
        : opens_at
          ? `Pendaftaran direncanakan dibuka ${formatDate(opens_at, { month: "long" })}.`
          : registrationSection.notOpen;

  return (
    <div className="grid items-start gap-3.5 rounded-3xl bg-[#ebe5da] p-[15px] sm:p-[22px] lg:grid-cols-[.82fr_1.18fr] lg:gap-[26px] lg:p-8">
      <div className="p-2 sm:px-1 sm:py-3">
        <Eyebrow>{registrationSection.eyebrow}</Eyebrow>
        <h2 id="registrasi-title" className="mb-[15px] mt-2.5 font-display text-[clamp(29px,3.2vw,43px)] font-extrabold leading-[1.12] tracking-[-0.035em]">
          {registrationSection.title}
        </h2>
        <ul className="mt-[22px] grid gap-[13px] text-[13px] font-semibold">
          <li className="flex items-center gap-2.5">
            <Icon name="calendar" className="size-[22px] text-deep" />
            {formatDate(program.starts_at, { month: "long" })}
            {program.schedule_status === "tentative" ? " • Jadwal usulan" : ""}
          </li>
          <li className="flex items-center gap-2.5">
            <Icon name="video" className="size-[22px] text-deep" />
            Zoom • Tautan hanya untuk peserta terkonfirmasi
          </li>
          <li className="flex items-center gap-2.5">
            <Icon name="shield" className="size-[22px] text-deep" />
            Data minimal: nama, email, pilihan lab
          </li>
        </ul>
      </div>

      {formAvailable ? (
        <div className="grid gap-[15px] rounded-[18px] border border-line bg-paper p-[18px] sm:p-[26px]">
          {program.is_demo ? (
            <p role="note" className="rounded-[9px] border border-[#ecd5c1] bg-[#fff6eb] px-3 py-2.5 text-xs text-[#6c4228]">
              <b>Mode demo:</b> program belum dikonfirmasi resmi; gunakan hanya untuk uji coba.
            </p>
          ) : null}
          {/* useSearchParams (prefill lab dari ?lab=) butuh Suspense di Cache Components. */}
          <Suspense fallback={<p role="status" className="text-sm text-muted">Memuat formulir…</p>}>
            <RegistrationForm programSlug={program.slug} labs={labs} privacyNoticeVersion={privacyNoticeVersion} />
          </Suspense>
        </div>
      ) : (
      <div className="grid gap-[15px] rounded-[18px] border border-line bg-paper p-[18px] sm:p-[26px]">
        <h3 className="font-display text-[23px] font-bold">Status pendaftaran</h3>
        <p role="status" className="rounded-[9px] border border-[#ecd5c1] bg-[#fff6eb] px-3 py-2.5 text-sm text-[#6c4228]">
          {program.is_demo ? <b>Mode demo: </b> : null}
          {statusText}
        </p>
        <div>
          <p className="text-[13px] font-bold">Alur setelah pendaftaran dibuka</p>
          <ol className="mt-2 grid list-decimal gap-1.5 pl-5 text-[13px] text-muted">
            {registrationSection.nextSteps.map((s) => (
              <li key={s}>{s}</li>
            ))}
          </ol>
        </div>
        <p className="text-center text-[11px] text-muted">
          Halaman ini tidak mengumpulkan data apa pun.
        </p>
      </div>
      )}
    </div>
  );
}
