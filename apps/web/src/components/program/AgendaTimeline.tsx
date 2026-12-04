import { Eyebrow } from "@/components/site/SectionHead";
import type { AgendaItem } from "@/lib/api/public-catalog";
import { formatTime } from "@/lib/format";

type Highlight = { eyebrow: string; title: string; body: string; tagline: string };

export function AgendaTimeline({ items, highlight }: { items: AgendaItem[]; highlight: Highlight }) {
  return (
    <div className="grid gap-6 lg:grid-cols-[.8fr_1.2fr]">
      <aside className="flex flex-col justify-between gap-[15px] rounded-[18px] bg-ink p-7 text-white">
        <div>
          <Eyebrow className="text-[#ffac81]">{highlight.eyebrow}</Eyebrow>
          <h3 className="mt-3.5 font-display text-[27px] font-bold leading-[1.12] tracking-[-0.035em]">{highlight.title}</h3>
          <p className="mt-[15px] text-sm text-[#c6cdd3]">{highlight.body}</p>
        </div>
        <div className="text-xs text-[#ffac81]">{highlight.tagline}</div>
      </aside>

      {items.length === 0 ? (
        <p className="rounded-[18px] border border-line bg-paper p-6 text-muted" role="status">
          Agenda belum dipublikasikan.
        </p>
      ) : (
        <ol className="rounded-[18px] border border-line bg-paper px-[13px] py-[7px] sm:px-6 sm:py-2.5">
          {items.map((item, i) => (
            <li
              key={`${item.starts_at}-${i}`}
              className="grid grid-cols-[55px_1fr_auto] items-center gap-[9px] border-b border-line py-3.5 last:border-b-0 sm:grid-cols-[76px_1fr_auto] sm:gap-[15px]"
            >
              <time dateTime={item.starts_at ?? undefined} className="text-xs font-extrabold text-deep sm:text-sm">
                {formatTime(item.starts_at)}
              </time>
              <div>
                <b className="text-xs sm:text-sm">{item.title}</b>
                {item.description ? <p className="text-xs text-muted">{item.description}</p> : null}
              </div>
              <small className="whitespace-nowrap text-[10px] text-muted sm:text-[11px]">
                {item.duration_minutes ? `${item.duration_minutes} mnt` : ""}
                {item.confirmation_status === "tentative" ? <span className="sr-only"> (tentatif)</span> : null}
              </small>
            </li>
          ))}
        </ol>
      )}
    </div>
  );
}
