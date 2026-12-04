/**
 * Placeholder E01 Foundation. Portal publik (ProgramHero, LabCard, AgendaTimeline, dst.)
 * dikerjakan di E02 dari data API yang dipublikasikan — bukan dari JS simulasi prototipe.
 */
export default function Home() {
  return (
    <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center gap-6 px-5 py-16">
      <p
        className="w-fit rounded-full border border-line bg-paper px-3 py-1 text-sm font-semibold text-deep"
        role="note"
      >
        Demo — program resmi belum dikonfirmasi
      </p>
      <h1 className="font-display text-4xl font-extrabold leading-tight sm:text-5xl">
        Buka Jalan
      </h1>
      <p className="text-lg text-muted">
        Bagian dari gagasan <strong className="text-ink">Punya Kesempatan Sama</strong>.
        Discover → Explore → Connect → Start.
      </p>
      <div className="rounded-bj border border-line bg-paper p-6">
        <p className="font-semibold">Buka Jalan 00 — Online Opportunity Lab</p>
        <p className="text-muted">Desember Edition: What’s Your Next Step?</p>
      </div>
    </main>
  );
}
