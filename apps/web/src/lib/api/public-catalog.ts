/**
 * Klien API publik (server-only) — Blueprint v1.1 §12.
 *
 * Hanya dipanggil dari Server Components. BACKEND_INTERNAL_URL tidak berprefix
 * NEXT_PUBLIC_ sehingga tidak pernah ikut ke bundle browser.
 *
 * Pola cache (Cache Components, Next 16):
 * - 200/404 dikembalikan sebagai nilai → boleh di-cache singkat.
 * - 5xx / jaringan gagal → dilempar → TIDAK di-cache; pemanggil menampilkan
 *   state error + retry, lalu request berikutnya mencoba lagi.
 */
import { cacheLife, cacheTag } from "next/cache";

export type RegistrationState = "not_open" | "open" | "closed";

export type Program = {
  slug: string;
  product: "buka-jalan";
  title: string;
  tagline: string | null;
  summary: string | null;
  starts_at: string | null;
  ends_at: string | null;
  timezone: string;
  delivery_mode: "online" | "offline" | "hybrid";
  participant_target_note: string | null;
  schedule_status: "tentative" | "confirmed";
  is_demo: boolean;
  registration: { state: RegistrationState; opens_at: string | null; closes_at: string | null };
};

export type LabCode = "career" | "skill" | "creator";

export type Lab = {
  code: LabCode;
  title: string;
  room_label: string | null;
  description: string | null;
  output: string | null;
  availability: "open" | "full" | "closed";
};

export type AgendaItem = {
  title: string;
  description: string | null;
  starts_at: string | null;
  duration_minutes: number | null;
  confirmation_status: "tentative" | "confirmed";
};

export type ProgramPage = { program: Program; labs: Lab[]; agenda: AgendaItem[] };

export type Result<T> = { ok: true; data: T } | { ok: false; code: "NOT_FOUND" };

export class CatalogUnavailableError extends Error {
  constructor(message = "Layanan katalog tidak dapat dihubungi.") {
    super(message);
    this.name = "CatalogUnavailableError";
  }
}

function baseUrl(): string {
  const url = process.env.BACKEND_INTERNAL_URL;
  if (!url) throw new CatalogUnavailableError("BACKEND_INTERNAL_URL belum diatur.");
  return url.replace(/\/+$/, "");
}

async function getJson<T>(path: string): Promise<Result<T>> {
  let res: Response;
  try {
    res = await fetch(`${baseUrl()}/api/v1${path}`, {
      headers: { Accept: "application/json", "X-Request-Id": crypto.randomUUID() },
      signal: AbortSignal.timeout(5000),
    });
  } catch {
    throw new CatalogUnavailableError();
  }

  if (res.status === 404) return { ok: false, code: "NOT_FOUND" };
  if (!res.ok) throw new CatalogUnavailableError(`API publik merespons ${res.status}.`);

  const body = (await res.json()) as { data: T };
  return { ok: true, data: body.data };
}

/** Data halaman program: program + lab + agenda (hanya published, AC01). */
export async function getProgramPage(slug: string): Promise<Result<ProgramPage>> {
  "use cache";
  cacheLife("minutes");
  cacheTag(`program:${slug}`);

  const program = await getJson<Program>(`/programs/${encodeURIComponent(slug)}`);
  if (!program.ok) return program;

  const [labs, agenda] = await Promise.all([
    getJson<Lab[]>(`/programs/${encodeURIComponent(slug)}/labs`),
    getJson<AgendaItem[]>(`/programs/${encodeURIComponent(slug)}/agenda`),
  ]);

  return {
    ok: true,
    data: {
      program: program.data,
      labs: labs.ok ? labs.data : [],
      agenda: agenda.ok ? agenda.data : [],
    },
  };
}

export type OpportunityCategory = "career" | "skill" | "business";

export type Opportunity = {
  id: string;
  category: OpportunityCategory;
  title: string;
  description: string | null;
  output: string | null;
  eligibility: string | null;
  cost_info: string | null;
  quota: number | null;
  location: string | null;
  deadline: string | null;
  source_url: string;
  last_verified_at: string | null;
  partner: { name: string; official_url: string | null; verified: boolean } | null;
};

/** Katalog peluang publik (published & belum lewat tenggat, AC10). Error → dilempar (tidak di-cache). */
export async function getOpportunities(slug: string, category: OpportunityCategory | null): Promise<Result<Opportunity[]>> {
  "use cache";
  cacheLife("minutes");
  cacheTag(`opportunities:${slug}`);

  const qs = category ? `?category=${category}` : "";
  return getJson<Opportunity[]>(`/programs/${encodeURIComponent(slug)}/opportunities${qs}`);
}
