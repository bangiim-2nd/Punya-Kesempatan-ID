/** Tampilan waktu: disimpan UTC, ditampilkan Asia/Jakarta (Blueprint §10, §8.4). */
const TZ = "Asia/Jakarta";

export function formatDate(iso: string | null, opts: Intl.DateTimeFormatOptions = {}): string {
  if (!iso) return "Belum ditetapkan";
  return new Intl.DateTimeFormat("id-ID", {
    timeZone: TZ,
    day: "numeric",
    month: "short",
    year: "numeric",
    ...opts,
  }).format(new Date(iso));
}

export function formatWeekday(iso: string | null): string {
  if (!iso) return "";
  return new Intl.DateTimeFormat("id-ID", { timeZone: TZ, weekday: "long" }).format(new Date(iso));
}

/** "19.30" — format jam Indonesia (titik). */
export function formatTime(iso: string | null): string {
  if (!iso) return "--.--";
  const parts = new Intl.DateTimeFormat("id-ID", {
    timeZone: TZ,
    hour: "2-digit",
    minute: "2-digit",
    hourCycle: "h23",
  }).formatToParts(new Date(iso));
  const hour = parts.find((p) => p.type === "hour")?.value ?? "--";
  const minute = parts.find((p) => p.type === "minute")?.value ?? "--";
  return `${hour}.${minute}`;
}

export function durationMinutes(startIso: string | null, endIso: string | null): number | null {
  if (!startIso || !endIso) return null;
  return Math.round((new Date(endIso).getTime() - new Date(startIso).getTime()) / 60000);
}
