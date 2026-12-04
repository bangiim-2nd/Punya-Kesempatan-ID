import Link from "next/link";
import { Icon, type IconName } from "@/components/icons";
import type { Lab, LabCode } from "@/lib/api/public-catalog";

const look: Record<LabCode, { icon: IconName; tone: string }> = {
  career: { icon: "brief", tone: "bg-[#fbe4d4] text-deep" },
  skill: { icon: "book", tone: "bg-[#e8efff] text-blue" },
  creator: { icon: "bulb", tone: "bg-[#eee8fa] text-purple" },
};

const availabilityLabel: Record<Lab["availability"], string | null> = {
  open: null,
  full: "Penuh — daftar tunggu",
  closed: "Ditutup",
};

export function LabCard({ lab, registrationOpen }: { lab: Lab; registrationOpen: boolean }) {
  const { icon, tone } = look[lab.code];
  const status = availabilityLabel[lab.availability];
  const headingId = `lab-${lab.code}`;

  return (
    <article aria-labelledby={headingId} className="flex flex-col gap-2.5 rounded-[18px] border border-line bg-paper p-5 sm:gap-[13px] lg:p-[25px]">
      <div className="flex items-center justify-between">
        <span className={`grid size-12 place-items-center rounded-[13px] ${tone}`}>
          <Icon name={icon} className="size-[25px]" />
        </span>
        <small className="text-[11px] font-bold text-muted">{status ?? lab.room_label}</small>
      </div>
      <h3 id={headingId} className="font-display text-xl font-bold leading-[1.12] tracking-[-0.035em]">
        {lab.title}
      </h3>
      {lab.description ? <p className="text-sm text-muted">{lab.description}</p> : null}
      {lab.output ? (
        <div className="mt-auto rounded-[9px] bg-cream px-3 py-2.5 text-xs">
          <b className="block text-[10px] uppercase tracking-[.8px] text-muted">Output sesi</b>
          {lab.output}
        </div>
      ) : null}
      {/* Pemilihan lab mengisi form registrasi di E04 (AC02). Saat belum dibuka → informasi status. */}
      <Link
        href={registrationOpen ? `?lab=${lab.code}#registrasi` : "#registrasi"}
        className="rounded-lg border border-line p-2.5 text-center text-[13px] font-bold hover:border-orange hover:bg-[#fff4ec]"
      >
        {registrationOpen ? `Pilih ${lab.title}` : `Info pendaftaran ${lab.title}`}
      </Link>
    </article>
  );
}
