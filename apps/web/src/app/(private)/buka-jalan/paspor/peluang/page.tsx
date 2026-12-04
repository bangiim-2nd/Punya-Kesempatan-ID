import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { Icon } from "@/components/icons";
import { NoPassport, PageHead } from "@/components/passport/PassportParts";
import { getOpportunities, type Opportunity, type OpportunityCategory } from "@/lib/api/public-catalog";
import { getMyPassport } from "@/lib/bff/server-session";
import { formatDate } from "@/lib/format";

/** Halaman pribadi: noindex (+ no-store dari next.config.ts untuk /buka-jalan/paspor/**). */
export const metadata: Metadata = {
  title: "Peluang",
  robots: { index: false, follow: false, nocache: true },
};

const SELF = "/buka-jalan/paspor/peluang";

const FILTERS: { key: string; label: string; category: OpportunityCategory | null }[] = [
  { key: "semua", label: "Semua", category: null },
  { key: "karier", label: "Karier", category: "career" },
  { key: "skill", label: "Skill", category: "skill" },
  { key: "usaha", label: "Usaha", category: "business" },
];

const CATEGORY_LABEL: Record<OpportunityCategory, string> = { career: "Karier", skill: "Skill", business: "Usaha" };

export default function OpportunitiesPage({ searchParams }: PageProps<"/buka-jalan/paspor/peluang">) {
  return (
    <Suspense fallback={<div className="py-16"><AuthLoading /></div>}>
      <Content searchParams={searchParams} />
    </Suspense>
  );
}

async function Content({ searchParams }: { searchParams: PageProps<"/buka-jalan/paspor/peluang">["searchParams"] }) {
  await connection();

  const raw = (await searchParams).kategori;
  const active = FILTERS.find((f) => f.key === raw) ?? FILTERS[0];

  let passport;
  let opportunities;
  try {
    passport = await getMyPassport();
    if (passport.state !== "ok") {
      opportunities = null;
    } else {
      const res = await getOpportunities(passport.passport.program.slug, active.category);
      opportunities = res.ok ? res.data : [];
    }
  } catch {
    return <AuthUnavailable retryHref={SELF} />;
  }
  if (passport.state === "anon") redirect(`/masuk?next=${SELF}`);
  if (passport.state === "none" || opportunities === null) return <NoPassport />;

  return (
    <div>
      <PageHead
        eyebrow="03 / Opportunity hub"
        title="Jelajahi peluang"
        lead="Peluang terkurasi untuk programmu. Selalu cek sumber dan syarat resmi sebelum mendaftar."
      />

      <nav aria-label="Filter kategori" className="mb-4 flex flex-wrap gap-2">
        {FILTERS.map((f) => (
          <Link
            key={f.key}
            href={f.category ? `${SELF}?kategori=${f.key}` : SELF}
            aria-current={f.key === active.key ? "true" : undefined}
            className="inline-flex min-h-10 items-center rounded-full border border-line bg-paper px-4 text-sm font-bold aria-[current=true]:border-ink aria-[current=true]:bg-ink aria-[current=true]:text-white"
          >
            {f.label}
          </Link>
        ))}
      </nav>

      <p role="status" className="sr-only">
        {opportunities.length} peluang{active.category ? ` kategori ${active.label}` : ""}.
      </p>

      {opportunities.length === 0 ? (
        <p className="rounded-[18px] border border-line bg-paper p-6 text-muted">
          Belum ada peluang yang dipublikasikan{active.category ? ` untuk kategori ${active.label}` : ""}.
        </p>
      ) : (
        <ul className="grid gap-3 lg:grid-cols-2">
          {opportunities.map((o) => (
            <OpportunityCard key={o.id} opportunity={o} />
          ))}
        </ul>
      )}

      <section aria-labelledby="gogg-title" className="mt-5 grid gap-2 rounded-[18px] border border-line bg-paper p-5">
        <h2 id="gogg-title" className="font-display text-lg font-bold">Give One, Get One</h2>
        <p className="text-sm text-muted">
          Konsep pertukaran kebutuhan dan kemampuan antarpeserta, dicocokkan fasilitator dengan persetujuan kedua pihak.
          Belum tersedia — tidak ada kontak pribadi yang dipublikasikan.
        </p>
      </section>
    </div>
  );
}

/** Sumber & syarat SELALU tampil (AC10). Tautan sumber dibuka di tab baru tanpa referer. */
function OpportunityCard({ opportunity: o }: { opportunity: Opportunity }) {
  const safeSource = /^https?:\/\//.test(o.source_url);
  return (
    <li className="grid content-start gap-2.5 rounded-[18px] border border-line bg-paper p-5">
      <div className="flex items-center justify-between gap-2">
        <span className="rounded-full bg-cream px-2.5 py-1 text-[11px] font-bold">{CATEGORY_LABEL[o.category]}</span>
        {o.deadline ? <small className="text-xs font-bold text-deep">Tenggat {formatDate(o.deadline + "T00:00:00+07:00")}</small> : null}
      </div>
      <h2 className="font-display text-lg font-bold">{o.title}</h2>
      {o.description ? <p className="text-sm text-muted">{o.description}</p> : null}

      <dl className="grid grid-cols-[96px_1fr] gap-x-3 gap-y-1 text-[13px]">
        {o.output ? (<><dt className="text-muted">Output</dt><dd>{o.output}</dd></>) : null}
        <dt className="text-muted">Syarat</dt>
        <dd>{o.eligibility ?? "Lihat sumber resmi"}</dd>
        <dt className="text-muted">Biaya</dt>
        <dd>{o.cost_info ?? "Lihat sumber resmi"}</dd>
        {o.location ? (<><dt className="text-muted">Lokasi</dt><dd>{o.location}</dd></>) : null}
        <dt className="text-muted">Penyedia</dt>
        <dd>
          {o.partner ? (
            <>
              {o.partner.name}{" "}
              <span className={o.partner.verified ? "text-green" : "text-muted"}>
                ({o.partner.verified ? "terverifikasi" : "belum diverifikasi"})
              </span>
            </>
          ) : (
            "Penyelenggara Buka Jalan"
          )}
        </dd>
      </dl>

      {safeSource ? (
        <a href={o.source_url} target="_blank" rel="noopener noreferrer" className="inline-flex w-fit items-center gap-1.5 text-sm font-bold text-deep underline">
          Lihat sumber resmi <Icon name="external" className="size-4" />
          <span className="sr-only">(membuka tab baru)</span>
        </a>
      ) : null}
    </li>
  );
}
