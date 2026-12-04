import { Icon, type IconName } from "@/components/icons";
import type { Program } from "@/lib/api/public-catalog";
import { durationMinutes, formatDate, formatTime, formatWeekday } from "@/lib/format";

const modeLabel: Record<Program["delivery_mode"], string> = {
  online: "Online via Zoom",
  offline: "Tatap muka",
  hybrid: "Hybrid",
};

export function EventFacts({ program }: { program: Program }) {
  const tentative = program.schedule_status === "tentative";
  const minutes = durationMinutes(program.starts_at, program.ends_at);
  const [target, targetNote] = program.participant_target_note?.split(" — ") ?? [];

  const facts: { icon: IconName; label: string; title: string; note: string }[] = [
    {
      icon: "calendar",
      label: "Tanggal",
      title: formatDate(program.starts_at),
      note: `${formatWeekday(program.starts_at)}${tentative ? " • tentatif" : ""}`,
    },
    {
      icon: "clock",
      label: "Waktu",
      title: `${formatTime(program.starts_at)}–${formatTime(program.ends_at)} WIB`,
      note: minutes ? `${minutes} menit` : "Durasi belum ditetapkan",
    },
    {
      icon: "video",
      label: "Lokasi",
      title: modeLabel[program.delivery_mode],
      // Link Zoom tidak pernah tampil publik — hanya untuk peserta confirmed (E04, AC05).
      note: "Link untuk peserta terkonfirmasi",
    },
    {
      icon: "users",
      label: "Peserta",
      title: target ?? "Kapasitas belum ditetapkan",
      note: targetNote ?? "Diumumkan sebelum pendaftaran",
    },
  ];

  return (
    <ul
      aria-label="Informasi rencana kegiatan"
      className="mt-3 grid grid-cols-2 gap-y-[13px] rounded-xl border border-line bg-paper px-1 py-[13px] sm:mt-4 sm:gap-y-4 sm:rounded-2xl sm:px-3 sm:py-5 lg:grid-cols-4 lg:gap-y-0"
    >
      {facts.map((f, i) => (
        <li
          key={f.icon}
          className={`flex items-center gap-[7px] px-[9px] py-0.5 sm:gap-[13px] sm:px-[17px] sm:py-1 ${
            i === 3 ? "" : i === 1 ? "lg:border-r lg:border-line" : "border-r border-line"
          }`}
        >
          <Icon name={f.icon} className="size-[19px] text-deep sm:size-[25px]" />
          <p>
            <span className="sr-only">{f.label}: </span>
            <b className="block text-xs leading-tight sm:text-[15px]">{f.title}</b>
            <small className="text-[10px] text-muted sm:text-[11px]">{f.note}</small>
          </p>
        </li>
      ))}
    </ul>
  );
}
