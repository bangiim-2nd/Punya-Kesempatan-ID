import Link from "next/link";
import { Wrap } from "@/components/site/SectionHead";

/** Loading state (fallback Suspense) — kerangka tanpa animasi berlebih. */
export function ProgramSkeleton() {
  return (
    <Wrap>
      <div aria-busy="true" aria-live="polite" className="mt-[26px] grid gap-4">
        <span className="sr-only">Memuat informasi program…</span>
        <div className="h-[420px] rounded-[27px] bg-ink/90 motion-safe:animate-pulse" />
        <div className="h-24 rounded-2xl border border-line bg-paper motion-safe:animate-pulse" />
      </div>
    </Wrap>
  );
}

/** Error state — API tidak dapat dihubungi. Tidak di-cache; reload = retry. */
export function ProgramUnavailable({ path }: { path: string }) {
  return (
    <Wrap>
      <div role="alert" className="mt-[26px] rounded-bj border border-line bg-paper p-8">
        <h1 className="font-display text-2xl font-extrabold">Informasi program sedang tidak tersedia</h1>
        <p className="mt-3 max-w-xl text-muted">
          Kami tidak dapat memuat jadwal dan pilihan lab saat ini. Silakan coba lagi beberapa saat lagi.
        </p>
        <Link
          href={path}
          prefetch={false}
          className="mt-5 inline-flex min-h-12 items-center rounded-[11px] bg-orange px-5 font-extrabold text-ink hover:bg-[#ff874b]"
        >
          Coba lagi
        </Link>
      </div>
    </Wrap>
  );
}
