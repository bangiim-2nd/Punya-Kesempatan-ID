import type { ReactNode } from "react";

export function Eyebrow({ children, className = "text-deep" }: { children: ReactNode; className?: string }) {
  return <div className={`text-[11px] font-extrabold uppercase tracking-[1.7px] ${className}`}>{children}</div>;
}

export function SectionHead({
  eyebrow,
  title,
  lead,
  id,
}: {
  eyebrow: string;
  title: string;
  lead?: string;
  id: string;
}) {
  return (
    <div className="mb-[18px] block items-end justify-between gap-8 sm:mb-6 lg:flex">
      <div>
        <Eyebrow>{eyebrow}</Eyebrow>
        <h2 id={id} className="mt-2.5 font-display text-[clamp(29px,3.2vw,43px)] font-extrabold leading-[1.12] tracking-[-0.035em]">
          {title}
        </h2>
      </div>
      {lead ? <p className="mt-3 max-w-[475px] text-muted lg:mt-0">{lead}</p> : null}
    </div>
  );
}

/** Wrapper lebar konten P1: min(1160px, 100% - gutter). */
export function Wrap({ children, className = "" }: { children: ReactNode; className?: string }) {
  return (
    <div className={`mx-auto w-[min(1160px,calc(100%-28px))] sm:w-[min(1160px,calc(100%-48px))] ${className}`}>
      {children}
    </div>
  );
}
