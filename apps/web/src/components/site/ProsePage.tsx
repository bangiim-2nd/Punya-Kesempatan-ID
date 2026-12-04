import type { ReactNode } from "react";
import { Eyebrow, Wrap } from "@/components/site/SectionHead";

export function ProsePage({
  eyebrow,
  title,
  status,
  children,
}: {
  eyebrow: string;
  title: string;
  status?: string;
  children: ReactNode;
}) {
  return (
    <Wrap className="max-w-3xl">
      <article className="mt-8 rounded-bj border border-line bg-paper p-6 sm:mt-12 sm:p-10">
        <Eyebrow>{eyebrow}</Eyebrow>
        <h1 className="mt-2.5 font-display text-[clamp(32px,5vw,48px)] font-extrabold leading-[1.1] tracking-[-0.035em]">
          {title}
        </h1>
        {status ? (
          <p role="note" className="mt-4 rounded-[9px] border border-[#ecd5c1] bg-[#fff6eb] px-3 py-2.5 text-sm text-[#6c4228]">
            {status}
          </p>
        ) : null}
        <div className="mt-6 grid gap-4 text-[15px] leading-relaxed text-[#3d454d] [&_h2]:mt-4 [&_h2]:font-display [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-ink [&_li]:ml-5 [&_li]:list-disc [&_ul]:grid [&_ul]:gap-1.5">
          {children}
        </div>
      </article>
    </Wrap>
  );
}
